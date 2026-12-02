<div
    x-data="{
        x: @entangle('data.focal_x', defer: true),
        y: @entangle('data.focal_y', defer: true),
        drag: false,
        init() {
            this.$watch('x', () => { this.updateCrosshair(); this.updatePreview(); });
            this.$watch('y', () => { this.updateCrosshair(); this.updatePreview(); });
        },
        setFocal(event) {
            const rect = this.$refs.preview.getBoundingClientRect();
            this.x = Math.round(clamp((event.clientX - rect.left) / rect.width, 0, 1) * 1000) / 1000;
            this.y = Math.round(clamp((event.clientY - rect.top) / rect.height, 0, 1) * 1000) / 1000;
        },
        updateCrosshair() {
            const marker = this.$refs.marker;
            if (marker) {
                marker.style.left = (this.x * 100) + '%';
                marker.style.top = (this.y * 100) + '%';
            }
        },
        updatePreview() {
            const images = document.querySelectorAll('[x-ref=\"preview-img\"]');
            images.forEach(img => {
                img.style.objectPosition = (this.x * 100) + '% ' + (this.y * 100) + '%';
            });
        },
        reset() {
            this.x = 0.5;
            this.y = 0.5;
        },
        keydownHandler(event) {
            const step = event.shiftKey ? 0.1 : 0.01;
            const delta = event.key === 'ArrowLeft' ? -step :
                event.key === 'ArrowRight' ? step :
                event.key === 'ArrowUp' ? -step :
                event.key === 'ArrowDown' ? step : 0;
            if (delta !== 0) {
                event.preventDefault();
                this.x = clamp(parseFloat(this.x || 0.5) + delta, 0, 1);
                this.y = clamp(parseFloat(this.y || 0.5) + delta, 0, 1);
            }
        },
    }"
    class="focal-point-picker"
>
    <img
        ref="preview"
        src="{{ $record->publicUrl('medium') ?? $record->originalUrl() }}"
        alt="{{ $record->altText(app()->getLocale()) }}"
        width="400"
        class="max-w-md max-h-64 rounded-lg border border-gray-300 cursor-pointer"
        @click="setFocal($event)"
        tabindex="0"
        aria-label="Focal point"
        aria-valuemin="0"
        aria-valuemax="1"
    >

    <div class="relative mt-2 inline-block" style="display: inline-block;">
        <span
            ref="marker"
            class="absolute -top-1 -left-1 w-4 h-4 bg-red-500 rounded-full border-2 border-white shadow"
            :style="{ left: x * 100 + '%', top: y * 100 + '%' }"
            aria-hidden="true"
        ></span>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('cms.media.focal_x_label') }}</label>
            <input
                type="number"
                step="0.001"
                min="0"
                max="1"
                wire:model.defer="data.focal_x"
                class="w-full border border-gray-300 rounded-md px-3 py-2 text-sm"
            >
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('cms.media.focal_y_label') }}</label>
            <input
                type="number"
                step="0.001"
                min="0"
                max="1"
                wire:model.defer="data.focal_y"
                class="w-full border border-gray-300 rounded-md px-3 py-2 text-sm"
            >
        </div>
    </div>

    <button
        type="button"
        @click="reset()"
        class="px-4 py-2 text-sm text-gray-600 border border-gray-300 rounded-md hover:bg-gray-100"
        aria-label="Reset to center"
    >
        Reset to centre
    </button>

    <div class="mt-6 flex gap-2 overflow-x-auto">
        <p class="text-xs text-gray-500 flex-shrink-0">{{ __('cms.media.crop_previews') }}</p>
        @foreach ($cropPresets as $handle => $preset)
            <div class="flex-shrink-0" style="width: {{ $preset->width }}px; height: {{ $preset->height }}px; border: 1px solid #d1d5db; border-radius: 4px;">
                <img
                    src="{{ $record->publicUrl($handle) ?? $record->originalUrl() }}"
                    style="object-position: {{ $record->focal_x * 100 }}% {{ $record->focal_y * 100 }}%"
                    alt="{{ $handle }}"
                    loading="lazy"
                >
            </div>
        @endforeach
    </div>
</div>

<script>
    function clamp(v, min, max) {
        return Math.max(min, Math.min(max, v));
    }
</script>