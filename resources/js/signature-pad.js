// Alpine.js signature board: draw with a finger, stylus or mouse.
// Every time the drawing changes it fires "sig-change" with { data } = a PNG data URL ('' when the board is empty),
// so the parent form can read it. The signature is checked again on the server before it is saved.

export default function signaturePad() {
    return {
        drawing: false,
        empty: true,
        ctx: null,
        last: null,

        init() {
            const c = this.$refs.canvas;
            const ratio = Math.max(window.devicePixelRatio || 1, 1);
            c.width = Math.round(c.clientWidth * ratio);
            c.height = Math.round(c.clientHeight * ratio);
            this.ctx = c.getContext('2d');
            this.ctx.scale(ratio, ratio);
            this.ctx.lineWidth = 2.4;
            this.ctx.lineCap = 'round';
            this.ctx.lineJoin = 'round';
            this.ctx.strokeStyle = '#111111';
            this.ctx.fillStyle = '#111111';
        },
        point(e) {
            const r = this.$refs.canvas.getBoundingClientRect();
            return { x: e.clientX - r.left, y: e.clientY - r.top };
        },
        start(e) {
            e.preventDefault();
            if (this.$refs.canvas.setPointerCapture) this.$refs.canvas.setPointerCapture(e.pointerId);
            this.drawing = true;
            this.last = this.point(e);
            this.ctx.beginPath();
            this.ctx.arc(this.last.x, this.last.y, 1.2, 0, Math.PI * 2);
            this.ctx.fill();
            this.empty = false;
        },
        move(e) {
            if (!this.drawing) return;
            e.preventDefault();
            const p = this.point(e);
            this.ctx.beginPath();
            this.ctx.moveTo(this.last.x, this.last.y);
            this.ctx.lineTo(p.x, p.y);
            this.ctx.stroke();
            this.last = p;
        },
        end() {
            if (!this.drawing) return;
            this.drawing = false;
            this.emit();
        },
        clear() {
            const c = this.$refs.canvas;
            this.ctx.clearRect(0, 0, c.clientWidth, c.clientHeight);
            this.empty = true;
            this.drawing = false;
            this.emit();
        },
        emit() {
            this.$dispatch('sig-change', { data: this.empty ? '' : this.$refs.canvas.toDataURL('image/png') });
        },
    };
}
