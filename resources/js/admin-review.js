// Alpine.js state for the admin review pop-up.
// Admin can only view a claim, plus decline / reinstate single lines of a PENDING claim.

export default function adminReview(claims, baseUrl) {
    return {
        openModal: false,
        selectedClaim: null,
        rejecting: false,
        claims,
        activeKey: null, // the line whose small panel is open
        reason: '',
        busy: false,
        err: '',

        // ---------- director signing (Awaiting Approval tab) ----------
        selected: [],   // ticked claim ids
        signing: false,
        signErr: '',
        sigData: '',

        // ---------- opening / closing ----------
        open(id) {
            this.selectedClaim = this.claims.find((c) => c.id === id);
            this.rejecting = false;
            this.activeKey = null;
            this.err = '';
            this.openModal = true;
        },
        close() {
            this.openModal = false;
            this.rejecting = false;
            this.activeKey = null;
        },

        // ---------- display helpers ----------
        item(key, field) {
            const i = this.selectedClaim && this.selectedClaim.items[key];
            return i ? i[field] : null;
        },
        fmt(n) {
            return n === null || n === undefined
                ? ''
                : Number(n).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },
        qty(key) {
            const v = this.item(key, 'unit_input');
            return v === null ? '' : Number(v).toLocaleString('en-MY', { maximumFractionDigits: 2 });
        },
        amt(key) {
            const v = this.item(key, 'amount');
            return v === null ? '—' : this.fmt(v);
        },
        // Receipts attached to one claim line, and the amounts the claimant added up for it.
        filesOf(key) {
            return this.selectedClaim ? this.selectedClaim.attachments.filter((a) => a.item_key === key) : [];
        },
        breakdownOf(key) {
            return this.item(key, 'breakdown') || '';
        },
        // Files not tied to a line (and every file of older claims).
        get generalFiles() {
            return this.selectedClaim ? this.selectedClaim.attachments.filter((a) => !a.item_key) : [];
        },
        noteOf(key) {
            const d = this.item(key, 'description') || '';
            return d.startsWith('Other: ') ? d.slice(7) : '';
        },
        // Valid (not declined) Travelling lines added together; includes an old single Travelling entry.
        get travellingTotal() {
            if (!this.selectedClaim) return 0;
            return Object.entries(this.selectedClaim.items)
                .filter(([k, i]) => k.startsWith('travelling') && !i.disallowed)
                .reduce((a, [, i]) => a + i.amount, 0);
        },
        get hasTravelling() {
            return !!this.selectedClaim && Object.keys(this.selectedClaim.items).some((k) => k.startsWith('travelling'));
        },
        claimTotal(id) {
            const c = this.claims.find((c) => c.id === id);
            return c ? c.total_amount : 0;
        },

        // ---------- line state ----------
        get items() {
            return this.selectedClaim ? Object.values(this.selectedClaim.items) : [];
        },
        get hasDisallowed() {
            return this.items.some((i) => i.disallowed);
        },
        get hasValid() {
            return this.items.some((i) => !i.disallowed);
        },
        isPending() {
            return !!this.selectedClaim && this.selectedClaim.status === 'pending';
        },
        canReview(key) {
            return this.isPending() && !!this.selectedClaim.items[key];
        },
        isOut(key) {
            return this.item(key, 'disallowed') === true;
        },
        reasonOf(key) {
            return this.item(key, 'disallow_reason') || '';
        },

        // ---------- disallow / restore ----------
        toggle(key) {
            if (!this.canReview(key)) return;
            this.err = '';
            this.reason = '';
            this.activeKey = this.activeKey === key ? null : key;
        },
        async send(key, action) {
            const line = this.selectedClaim.items[key];
            if (!line || this.busy) return;

            if (action === 'disallow' && !this.reason.trim()) {
                this.err = 'Please enter a reason for declining.';
                return;
            }

            this.busy = true;
            this.err = '';
            try {
                const res = await fetch(`${baseUrl}/${this.selectedClaim.id}/items/${line.id}/${action}`, {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({ reason: this.reason }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error((data.errors && data.errors.reason && data.errors.reason[0]) || data.message || 'Could not update this line.');

                // Replace the claim with the server's recalculated version.
                const idx = this.claims.findIndex((c) => c.id === data.claim.id);
                this.claims[idx] = data.claim;
                this.selectedClaim = this.claims[idx];
                this.activeKey = null;
                this.reason = '';
            } catch (e) {
                this.err = e.message;
            } finally {
                this.busy = false;
            }
        },

        // ---------- ticking claims ----------
        toggleAll(ids, checked) {
            this.selected = checked ? [...ids] : [];
        },
        get selectedClaims() {
            return this.claims.filter((c) => this.selected.includes(c.id));
        },
        get selectedTotal() {
            return this.selectedClaims.reduce((a, c) => a + Number(c.total_amount), 0);
        },
        // One PDF, one claim per page (opens in a new tab: print it or save it).
        pdfUrl(full = false) {
            return `${baseUrl}/form?` + this.selected.map((id) => 'ids[]=' + id).join('&') + (full ? '&full=1' : '');
        },

        // ---------- signing (panel at the top of Awaiting Approval) ----------
        async confirmSign() {
            if (this.signing) return;
            if (!this.selected.length) {
                this.signErr = 'Tick at least one claim first.';
                return;
            }
            if (!this.sigData) {
                this.signErr = 'The Immediate Superior needs to sign in the box first.';
                return;
            }
            this.signing = true;
            this.signErr = '';
            try {
                const res = await fetch(`${baseUrl}/sign`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({ ids: this.selected, signature: this.sigData }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const first = data.errors ? Object.values(data.errors)[0][0] : null;
                    throw new Error(first || data.message || 'Could not save the signature. Please try again.');
                }
                window.location.reload(); // the green message and the updated lists come from the server
            } catch (e) {
                this.signErr = e.message;
                this.signing = false;
            }
        },
    };
}
