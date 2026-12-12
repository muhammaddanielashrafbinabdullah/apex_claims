<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Claim form</title>
<style>
    @page { margin: 16px 28px; }
    body { font-family: Helvetica, Arial, sans-serif; font-size: 8px; color: #0f172a; }
    table { width: 100%; border-collapse: collapse; }
    .bar { background: #1e293b; color: #fff; text-align: center; font-weight: bold; font-size: 9px; padding: 3px 6px; }
    .sec { border: 1.5px solid #1e293b; }
    .lbl { font-size: 7.5px; font-weight: bold; padding: 2px 6px 0; }
    .val { border: 1px solid #94a3b8; background: #f1f5f9; padding: 2px 5px; min-height: 9px; height: 10px; margin: 1px 6px 3px; }
    .grid td { width: 50%; vertical-align: top; }

    .claims { border: 1.5px solid #1e293b; table-layout: fixed; }
    .claims td { border-bottom: 1px solid #cbd5e1; padding: 1.5px 3px; vertical-align: middle; font-size: 7.4px; }
    .claims tr.t td { border-top: 1px solid #94a3b8; }
    .hint td { background: #f8fafc; text-align: center; font-size: 7px; color: #334155; padding: 2px 4px; }
    .ttl { font-weight: bold; }
    .small { font-size: 6.4px; color: #64748b; }
    .part { padding-left: 9px; color: #334155; }
    .box { border: 1px solid #64748b; background: #fff; text-align: right; padding: 1px 4px; height: 9px; }
    .amt { border: 1px solid #64748b; background: #f1f5f9; text-align: right; padding: 1px 4px; height: 9px; }
    .ccy { text-align: right; font-weight: bold; }
    .in { width: 100%; border-collapse: collapse; }
    .in td { border: 0 !important; padding: 0 !important; }
    .total td { background: #f1f5f9; font-weight: bold; font-size: 9px; border-top: 1.5px solid #1e293b; }
    .total .amt { border: 1.5px solid #1e293b; background: #fff; }
    .sigcell { border-top: 1.5px solid #1e293b; padding: 5px 8px !important; }
    .conf { font-size: 7.4px; font-weight: bold; margin-bottom: 2px; }
    .sigbox { height: 36px; width: 190px; border-bottom: 1px solid #0f172a; text-align: center; }
    .sigbox img { max-height: 34px; max-width: 170px; }
    .cap { font-size: 7.4px; font-weight: bold; margin-top: 1px; }
    .page { page-break-after: always; }
    .page.last { page-break-after: auto; }
</style>
</head>
<body>
@foreach ($pages as $i => $p)
    @php
        $c = $p['claim'];
        $period = strtoupper(\Carbon\Carbon::create($c->claim_year, $c->claim_month, 1)->format('F Y'));
        $submitted = $c->submitted_at ? $c->submitted_at->timezone($tz)->format('d/m/Y') : '';
        $signed = $c->director_signed_at ? $c->director_signed_at->timezone($tz)->format('d/m/Y') : '';
        $tripStart = $c->trip_date ? $c->trip_date->format('d/m/Y') : '';
        $tripEnd = $c->trip_end_date ? $c->trip_end_date->format('d/m/Y') : '';
    @endphp
    <div class="page {{ $loop->last ? 'last' : '' }}">
        {{-- Logo + claim reference --}}
        <table>
            <tr>
                <td style="width:50%; vertical-align:middle">@if ($p['logo'])<img src="{{ $p['logo'] }}" style="height:40px">@endif</td>
                <td style="text-align:right; vertical-align:middle">
                    <div style="font-size:11px; font-weight:bold; color:#1e293b">STAFF CLAIM FORM</div>
                    <div style="font-size:8px; color:#475569">Claim of {{ $period }}</div>
                    <div style="font-size:8px; color:#475569">Claim No: <strong>{{ $c->claim_number }}</strong> &nbsp;|&nbsp; Submitted: {{ $submitted }}</div>
                </td>
            </tr>
        </table>

        {{-- Claimant details --}}
        <table class="sec" style="margin-top:5px">
            <tr><td colspan="2" class="bar">Claimant Details</td></tr>
            <tr class="grid">
                <td>
                    <div class="lbl">Full Name</div><div class="val">{{ $c->full_name }}</div>
                    <div class="lbl">Designation</div><div class="val">{{ $c->designation }}</div>
                    <div class="lbl">Department</div><div class="val">{{ $c->department }}</div>
                    <div class="lbl">Staff No</div><div class="val">{{ $c->staff_no }}</div>
                    <div class="lbl">Bank &amp; Account No</div><div class="val">{{ $c->bank_account }}</div>
                </td>
                <td>
                    <div class="lbl">Vehicle registration no</div><div class="val">{{ $c->vehicle_reg_no }}</div>
                    <div class="lbl">Type</div><div class="val">{{ $c->vehicle_type }}</div>
                    <div class="lbl">Vehicle Model</div><div class="val">{{ $c->vehicle_model }}</div>
                    <div class="lbl">Capacity</div><div class="val">{{ $c->vehicle_capacity }}</div>
                    <div class="lbl">Ownership</div><div class="val">{{ $c->vehicle_ownership }}</div>
                </td>
            </tr>
        </table>

        {{-- Trip details --}}
        <table class="sec" style="margin-top:5px">
            <tr><td colspan="2" class="bar">Trip Details</td></tr>
            <tr class="grid">
                <td><div class="lbl">From</div><div class="val">{{ $c->trip_from }}</div></td>
                <td><div class="lbl">To</div><div class="val">{{ $c->trip_to }}</div></td>
            </tr>
            <tr class="grid">
                <td><div class="lbl">Start Date</div><div class="val">{{ $tripStart }}</div></td>
                <td><div class="lbl">End Date</div><div class="val">{{ $tripEnd }}</div></td>
            </tr>
            <tr>
                <td colspan="2"><div class="lbl">Job Description &amp; Location</div><div class="val" style="height:auto">{{ $c->trip_job }}</div></td>
            </tr>
        </table>

        {{-- Types of Claims allowed: same table as the claim form --}}
        <table class="claims" style="margin-top:5px">
            <colgroup>
                <col style="width:22.7%"><col style="width:13.6%"><col style="width:15.2%"><col style="width:16.7%"><col style="width:15.2%"><col style="width:4.5%"><col style="width:12.1%">
            </colgroup>
            <tr><td colspan="7" class="bar" style="border-bottom:0">Types of Claims allowed</td></tr>
            <tr class="hint"><td colspan="7">
                <div><strong>*1</strong> = First 14 days of travel &nbsp;&middot;&nbsp; <strong>*2</strong> = 15th day of travel onwards</div>
                <div><strong>Hardship allowance (Office work)</strong> = Administrative work &nbsp;&middot;&nbsp; <strong>Hardship allowance (Site work)</strong> = Physical / Manual work</div>
            </td></tr>

            @foreach ($p['table'] as $r)
                @if ($r['kind'] === 'travelling')
                    <tr class="t">
                        <td colspan="5" class="ttl">Travelling</td>
                        <td class="ccy">RM</td>
                        <td><div class="amt">{{ number_format($r['total'], 2) }}</div></td>
                    </tr>
                @elseif ($r['kind'] === 'extra')
                    <tr class="t">
                        <td colspan="5">{{ $r['label'] }}</td>
                        <td class="ccy">RM</td>
                        <td><div class="amt">{{ number_format($r['amount'], 2) }}</div></td>
                    </tr>
                @else
                    <tr class="{{ $r['title'] !== '' ? 't' : '' }}">
                        <td>
                            @if ($r['title'] !== '')<div class="ttl">{{ $r['title'] }}</div>@endif
                            @if ($r['sub'] !== '')<div class="small">{{ $r['sub'] }}</div>@endif
                            @if ($r['part'] !== '' && ! $r['isText'])<div class="part">{{ $r['part'] }}</div>@endif
                            @if ($r['isText'])<div class="part">{{ $r['typed'] !== '' ? $r['typed'] : 'Other (please specify)' }}</div>@endif
                        </td>

                        @if ($r['layout'] === 'mileage')
                            <td>{{ $r['tier'] }}</td>
                            <td></td>
                            <td>
                                <table class="in"><tr><td><div class="box">{{ $r['input'] }}</div></td><td style="width:14px; padding-left:3px !important; font-weight:bold">km</td></tr></table>
                            </td>
                            <td>{{ $r['rate'] }}</td>
                        @else
                            <td>
                                @if ($r['unit'] === 'RM')
                                    <table class="in"><tr><td style="width:14px; font-weight:bold">RM</td><td><div class="box">{{ $r['input'] }}</div></td></tr></table>
                                @else
                                    <div class="box">{{ $r['input'] }}</div>
                                @endif
                            </td>
                            <td>{{ $r['unit'] === 'RM' ? '' : $r['unit'] }}</td>
                            <td>{{ $r['rate'] }}</td>
                            <td>{{ $r['rule'] }}</td>
                        @endif

                        <td class="ccy">RM</td>
                        <td><div class="amt">{{ number_format($r['amount'], 2) }}</div></td>
                    </tr>
                @endif
            @endforeach

            <tr class="total">
                <td colspan="5" style="text-align:right">TOTAL</td>
                <td class="ccy">RM</td>
                <td><div class="amt">{{ number_format((float) $c->total_amount, 2) }}</div></td>
            </tr>

            {{-- Signatures inside the table, at the bottom: claimant, then Immediate Superior right below --}}
            <tr>
                <td colspan="7" class="sigcell" style="border-bottom:1.5px solid #0f172a">
                    <div style="page-break-inside: avoid">
                        <div class="conf">I verify that the above claims are correct.</div>
                        <div class="sigbox">@if ($p['claimantSignature'])<img src="{{ $p['claimantSignature'] }}">@endif</div>
                        <div class="cap">Signature of Claimant &nbsp;&nbsp;<span style="font-weight:normal">Date: {{ $c->declared_at ? $c->declared_at->timezone($tz)->format('d/m/Y') : '' }}</span></div>
                    </div>
                </td>
            </tr>
            {{-- Full-width line (edge to edge) between the two signatures --}}
            <tr style="page-break-inside: avoid">
                <td colspan="7" class="sigcell" style="border-top:1.5px solid #0f172a; padding-top:6px !important">
                    <div style="page-break-inside: avoid">
                        <div class="conf">It is hereby confirmed that this staff has completed the tasks stated in this claim on the dates and sites/places mentioned.</div>
                        <div class="sigbox">@if ($p['directorSignature'])<img src="{{ $p['directorSignature'] }}">@endif</div>
                        <div class="cap">Signature of Immediate Superior &nbsp;&nbsp;<span style="font-weight:normal">Date: {{ $signed }}</span></div>
                    </div>
                </td>
            </tr>
        </table>

        @if ($p['attachmentCount'])
            <div style="margin-top:4px; font-size:7px; color:#475569">Attachments on record: {{ $p['attachmentCount'] }} file(s) (receipts / supporting documents).</div>
        @endif
    </div>
@endforeach
</body>
</html>
