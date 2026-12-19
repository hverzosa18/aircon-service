@props(['model', 'label' => 'Customer signature', 'id'])
{{-- Canvas signature pad. Writes a PNG data URL to the Livewire property named by $model. --}}
<div
    x-data="{
        drawing: false,
        empty: true,
        ctx: null,
        init() {
            const canvas = this.$refs.canvas;
            const ratio = Math.max(window.devicePixelRatio || 1, 1);
            canvas.width = canvas.offsetWidth * ratio;
            canvas.height = canvas.offsetHeight * ratio;
            this.ctx = canvas.getContext('2d');
            this.ctx.scale(ratio, ratio);
            this.ctx.lineWidth = 2.5;
            this.ctx.lineCap = 'round';
            this.ctx.lineJoin = 'round';
            this.ctx.strokeStyle = '#0f172a';
            window.addEventListener('signature-saved', (e) => {
                const model = e.detail?.model ?? e.detail?.[0]?.model;
                if (!model || model === '{{ $model }}') this.clear();
            });
        },
        point(e) {
            const r = this.$refs.canvas.getBoundingClientRect();
            return [e.clientX - r.left, e.clientY - r.top];
        },
        down(e) {
            this.drawing = true;
            this.$refs.canvas.setPointerCapture(e.pointerId);
            const [x, y] = this.point(e);
            this.ctx.beginPath();
            this.ctx.moveTo(x, y);
            this.ctx.lineTo(x + 0.1, y + 0.1);
            this.ctx.stroke();
        },
        move(e) {
            if (!this.drawing) return;
            const [x, y] = this.point(e);
            this.ctx.lineTo(x, y);
            this.ctx.stroke();
        },
        up() {
            if (!this.drawing) return;
            this.drawing = false;
            this.empty = false;
            $wire.set('{{ $model }}', this.$refs.canvas.toDataURL('image/png'), false);
        },
        clear() {
            const c = this.$refs.canvas;
            this.ctx.save();
            this.ctx.setTransform(1, 0, 0, 1, 0, 0);
            this.ctx.clearRect(0, 0, c.width, c.height);
            this.ctx.restore();
            this.empty = true;
            $wire.set('{{ $model }}', null, false);
        },
    }"
    wire:ignore.self
    class="select-none"
>
    <div class="mb-1.5 flex items-center justify-between">
        <span class="field-label mb-0" id="{{ $id }}-label">{{ $label }}</span>
        <button type="button" x-on:click="clear()" x-show="!empty" class="inline-flex min-h-11 cursor-pointer items-center px-2 text-sm font-semibold text-primary">Clear</button>
    </div>
    <div wire:ignore>
        <canvas
            x-ref="canvas"
            x-on:pointerdown.prevent="down($event)"
            x-on:pointermove.prevent="move($event)"
            x-on:pointerup="up()"
            x-on:pointercancel="up()"
            role="img"
            aria-labelledby="{{ $id }}-label"
            class="h-40 w-full touch-none rounded-lg border-2 border-dashed border-slate-300 bg-white"
        ></canvas>
    </div>
    <p class="mt-1 text-xs text-muted-foreground" x-show="empty">Sign inside the box with a finger.</p>
</div>
