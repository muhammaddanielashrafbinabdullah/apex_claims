<?php

namespace App\Services;

use App\Models\Claim;
use App\Models\ClaimAttachment;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Printable claim form (one claim per A4 page, in the company template) and, optionally, the claim form
 * followed by every receipt / supporting document, one per A4 page.
 *
 *   Form only .................. composer require dompdf/dompdf
 *   Form + attachments ......... composer require setasign/fpdf setasign/fpdi   (as well)
 */
class ClaimPdf
{
    private const PAGE_W = 210;   // mm
    private const PAGE_H = 297;
    private const MARGIN = 10;
    private const TOP = 18;       // below the attachment header

    /** @param  Collection<int, Claim>  $claims */
    public function render(Collection $claims, bool $withAttachments = false): string
    {
        // collect([$claim]) is a plain Collection (no load()), so rebuild an Eloquent collection first
        $claims = new \Illuminate\Database\Eloquent\Collection($claims->all());
        $claims->load(['items', 'user', 'attachments']);

        if (! $withAttachments) {
            return $this->formPdf($claims);
        }

        return $this->merged($claims);
    }

    /** A plain page (opens fine in the new tab) instead of a crash screen when a PDF cannot be made. */
    public static function errorResponse(string $message, int $status = 500)
    {
        $safe = e($message);

        return response(
            '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Cannot open PDF</title></head>'
            .'<body style="font-family:Arial,sans-serif;max-width:560px;margin:15vh auto;padding:0 20px;color:#1e293b">'
            .'<h2 style="color:#b91c1c">The PDF could not be opened</h2><p>'.$safe.'</p>'
            .'<p style="color:#64748b">You can close this tab and try again. If it keeps happening, tell the system administrator.</p></body></html>',
            $status,
            ['Content-Type' => 'text/html; charset=UTF-8']
        );
    }

    // ------------------------------------------------------------------ claim form (dompdf)

    private function formPdf(Collection $claims): string
    {
        $pages = $claims->map(fn (Claim $c) => [
            'claim' => $c,
            'table' => $this->formRows($c),
            'logo' => $this->logo(),
            'attachmentCount' => $c->attachments->count(),
            'claimantSignature' => SignatureStore::dataUri($c->claimant_signature),
            'directorSignature' => SignatureStore::dataUri($c->director_signature),
        ])->all();

        $html = view('pdf.claim-form', [
            'pages' => $pages,
            'tz' => config('claim_rates.timezone'),
        ])->render();

        $dir = storage_path('app/dompdf');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'Helvetica');
        $options->set('fontDir', $dir);
        $options->set('fontCache', $dir);
        $options->set('tempDir', $dir);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    // ------------------------------------------------------------------ form + attachments (FPDI)

    private function merged(Collection $claims): string
    {
        if (! class_exists(\setasign\Fpdi\Fpdi::class)) {
            throw new \RuntimeException('The "with attachments" print needs one more package. In the terminal run: composer require setasign/fpdf setasign/fpdi');
        }

        $pdf = new \setasign\Fpdi\Fpdi('P', 'mm', 'A4');
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins(self::MARGIN, self::MARGIN, self::MARGIN);

        foreach ($claims as $claim) {
            // 1) the claim form
            $form = $this->formPdf(collect([$claim]));
            $count = $pdf->setSourceFile(\setasign\Fpdi\PdfParser\StreamReader::createByString($form));
            for ($i = 1; $i <= $count; $i++) {
                $tpl = $pdf->importPage($i);
                $size = $pdf->getTemplateSize($tpl);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($tpl);
            }

            // 2) every attachment, one per page
            $attachments = $this->orderedAttachments($claim);
            $total = $attachments->count();
            foreach ($attachments->values() as $n => $att) {
                $this->addAttachment($pdf, $claim, $att, $n + 1, $total);
            }
        }

        return $pdf->Output('S');
    }

    private function addAttachment(\setasign\Fpdi\Fpdi $pdf, Claim $claim, ClaimAttachment $att, int $n, int $total): void
    {
        $label = $this->attachmentLabel($claim, $att);
        $head = "Claim #{$claim->claim_number} | {$claim->full_name} | Attachment {$n} of {$total} | {$label}";
        $path = Storage::disk('local')->exists($att->file_path) ? Storage::disk('local')->path($att->file_path) : null;

        try {
            if (! $path) {
                throw new \RuntimeException('File not found');
            }

            if ($att->file_type === 'pdf') {
                $pages = $pdf->setSourceFile($path);
                for ($p = 1; $p <= $pages; $p++) {
                    $tpl = $pdf->importPage($p);
                    $size = $pdf->getTemplateSize($tpl);
                    $pdf->AddPage('P', 'A4');
                    $this->header($pdf, $head.($pages > 1 ? " | page {$p} of {$pages}" : ''));
                    [$x, $y, $w, $h] = $this->fit((float) $size['width'], (float) $size['height']);
                    $pdf->useTemplate($tpl, $x, $y, $w, $h);
                }

                return;
            }

            // JPG receipt (turned upright first when the phone stored it sideways)
            [$file, $temp] = $this->upright($path);
            try {
                $info = @getimagesize($file);
                if (! $info) {
                    throw new \RuntimeException('Not an image');
                }
                $pdf->AddPage('P', 'A4');
                $this->header($pdf, $head);
                [$x, $y, $w, $h] = $this->fit((float) $info[0], (float) $info[1]);
                $pdf->Image($file, $x, $y, $w, $h, 'JPG');
            } finally {
                if ($temp) {
                    @unlink($temp);
                }
            }
        } catch (\Throwable $e) {
            // A file that cannot be embedded gets a clear note instead of breaking the whole print.
            report($e);
            $pdf->AddPage('P', 'A4');
            $this->header($pdf, $head);
            $pdf->SetFont('Helvetica', '', 11);
            $pdf->SetXY(self::MARGIN, 40);
            $pdf->MultiCell(self::PAGE_W - 2 * self::MARGIN, 6, $this->latin("This file could not be placed on the page:\n".$att->original_name."\n\nOpen it from the claim in the system to see it."));
        }
    }

    private function header(\setasign\Fpdi\Fpdi $pdf, string $text): void
    {
        $pdf->SetFont('Helvetica', '', 8.5);
        $pdf->SetTextColor(38, 60, 118);
        $pdf->SetXY(self::MARGIN, 8);
        $pdf->Cell(self::PAGE_W - 2 * self::MARGIN, 5, $this->latin($text), 0, 0, 'L');
        $pdf->SetDrawColor(38, 60, 118);
        $pdf->SetLineWidth(0.3);
        $pdf->Line(self::MARGIN, 14, self::PAGE_W - self::MARGIN, 14);
        $pdf->SetTextColor(0, 0, 0);
    }

    /** Largest size that fits the A4 body without cropping; centred. @return array{0: float, 1: float, 2: float, 3: float} */
    private function fit(float $w, float $h): array
    {
        $maxW = self::PAGE_W - 2 * self::MARGIN;
        $maxH = self::PAGE_H - self::TOP - self::MARGIN;
        $scale = min($maxW / max($w, 0.01), $maxH / max($h, 0.01));
        $outW = $w * $scale;
        $outH = $h * $scale;

        return [self::MARGIN + ($maxW - $outW) / 2, self::TOP + ($maxH - $outH) / 2, $outW, $outH];
    }

    /** @return array{0: string, 1: ?string} [file to use, temp file to delete afterwards] */
    private function upright(string $path): array
    {
        if (! function_exists('exif_read_data') || ! function_exists('imagecreatefromjpeg') || ! function_exists('imagerotate')) {
            return [$path, null];
        }

        $exif = @exif_read_data($path);
        $angle = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle === 0) {
            return [$path, null];
        }

        $img = @imagecreatefromjpeg($path);
        if (! $img) {
            return [$path, null];
        }
        $rot = imagerotate($img, $angle, 0);
        imagedestroy($img);
        if (! $rot) {
            return [$path, null];
        }

        $tmp = tempnam(sys_get_temp_dir(), 'apx');
        imagejpeg($rot, $tmp, 92);
        imagedestroy($rot);

        return [$tmp, $tmp];
    }

    /** Receipts in claim-line order (same order as the form), then the other supporting documents. */
    private function orderedAttachments(Claim $claim): Collection
    {
        $order = collect(config('claim_rates.rows'))->pluck('key')->flip();

        return $claim->attachments->sortBy(fn (ClaimAttachment $a) => [
            $a->item_key === null ? 1 : 0,
            $order->get($a->item_key, 999),
            $a->id,
        ])->values();
    }

    private function attachmentLabel(Claim $claim, ClaimAttachment $att): string
    {
        if ($att->item_key === null) {
            return 'Supporting document';
        }
        $item = $claim->items->firstWhere('item_key', $att->item_key);

        return $item ? $this->nameFor($item) : 'Receipt';
    }

    /** PDF base fonts only know basic Latin letters. */
    private function latin(string $text): string
    {
        return Str::ascii($text);
    }

    // ------------------------------------------------------------------ claim lines

    /** The Apex logo (without the "Claims Portal" line), embedded so the PDF needs no web access. */
    private function logo(): ?string
    {
        $path = public_path('images/logo-apex-origin.png');

        return is_file($path) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($path)) : null;
    }

    private function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.') ?: '0';
    }

    /**
     * Rows of the "Types of Claims allowed" table, in EXACTLY the same order and wording as the claim form
     * (resources/views/claims/create.blade.php): every row is printed; rows the claimant used are filled in.
     * Declined lines print as unused, so the printed total always equals the approved total.
     *
     * Each entry: kind = 'row' | 'travelling' (heading line with the running total) | 'extra' (old claim line).
     *
     * @return array<int, array<string, mixed>>
     */
    private function formRows(Claim $claim): array
    {
        $config = collect(config('claim_rates.rows'))->values();
        $used = $claim->items->where('disallowed', false)->groupBy('item_key');

        $travelTotal = (float) $claim->items->where('disallowed', false)
            ->filter(fn ($i) => str_starts_with((string) $i->item_key, 'travelling_'))->sum('amount');

        $out = [];
        foreach ($config as $row) {
            if ($row['key'] === 'travelling_fuel') {
                $out[] = ['kind' => 'travelling', 'total' => $travelTotal];
            }

            $items = $used->get($row['key'], collect());
            $item = $items->first();

            // "Other (please specify)" only prints when the claimant filled it in.
            if (! empty($row['text']) && ! $item) {
                continue;
            }

            $input = '';
            if ($item) {
                $input = $item->breakdown ?: $this->num((float) $items->sum(fn ($i) => (float) $i->unit_input));
            }

            $typed = ($item && str_starts_with((string) $item->description, 'Other: ')) ? substr((string) $item->description, 7) : '';

            $out[] = [
                'kind' => 'row',
                'layout' => $row['layout'],
                'title' => $row['title'] ?? '',
                'sub' => $row['sub'] ?? '',
                'part' => $row['part'] ?? '',
                'isText' => ! empty($row['text']),
                'typed' => $typed,
                'tier' => $row['tier'] ?? '',
                'unit' => $row['unit'] ?? '',
                'rate' => $row['rate_text'] ?? '',
                'rule' => $row['rule'] ?? '',
                'input' => $input,
                'amount' => (float) $items->sum('amount'),
            ];
        }

        // Claims made before the current matrix existed may hold a line that is not in it (e.g. old "Travelling").
        $known = $config->pluck('key')->all();
        foreach ($used as $key => $items) {
            if (! in_array($key, $known, true)) {
                $first = $items->first();
                $out[] = [
                    'kind' => 'extra',
                    'label' => $first->description ?: $first->category,
                    'amount' => (float) $items->sum('amount'),
                ];
            }
        }

        return $out;
    }

    private function rows(): Collection
    {
        return collect(config('claim_rates.rows'))->merge(config('claim_rates.legacy_rows', []))->keyBy('key');
    }

    private function nameFor($item): string
    {
        $row = $this->rows()->get($item->item_key, []);
        $group = $row['group'] ?? $item->category;
        $label = $row['label'] ?? $item->description;

        if (str_starts_with((string) $item->description, 'Other: ')) {
            return 'Travelling - '.$item->description;
        }
        if ($label === $group || str_starts_with((string) $label, (string) $group)) {
            return (string) $label;
        }

        return $group.' - '.$label;
    }
}
