@php
    $offsetTimeFrom = old('offset_time_from', $offsetTimeFrom ?? '');
    $offsetTimeTo = old('offset_time_to', $offsetTimeTo ?? '');
    $offsetTimeDisplay = static function (?string $value): string {
        if (preg_match('/^(\d{2}):(\d{2})/', (string) $value, $matches) !== 1) {
            return '';
        }
        $hour = (int) $matches[1];
        $minute = (int) $matches[2];
        $hour12 = $hour % 12 === 0 ? 12 : $hour % 12;

        return sprintf('%02d:%02d %s', $hour12, $minute, $hour < 12 ? 'AM' : 'PM');
    };
@endphp
<div class="border-t border-gray-200 pt-4 mt-4">
    <h2 class="text-sm font-semibold text-gray-900 mb-2">Offset Details</h2>
    <p class="text-xs text-gray-500 mb-3">
        Choose <strong>Time From</strong> and <strong>Time To</strong> between <strong>8:00 AM</strong> and <strong>10:00 PM</strong>.
        The time gap is deducted from your overtime balance.
    </p>
</div>

<div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
    <div>
        <label for="offset_time_from_display" class="block text-sm font-medium text-gray-700 mb-2">
            Time From <span class="text-red-500">*</span>
        </label>
        <div class="relative" data-offset-time-field="from">
            <input type="text" id="offset_time_from_display" value="{{ $offsetTimeDisplay($offsetTimeFrom) }}"
                   placeholder="--:-- --" readonly autocomplete="off"
                   class="w-full px-4 py-3 pr-10 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 cursor-pointer bg-white">
            <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-gray-500" aria-hidden="true">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
            </span>
            <input type="hidden" name="offset_time_from" id="offset_time_from" value="{{ $offsetTimeFrom }}">
            <div class="offset-time-picker hidden absolute z-30 mt-1 w-full rounded-lg border border-gray-200 bg-white shadow-lg" data-offset-picker></div>
        </div>
        @error('offset_time_from')
            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
        @enderror
    </div>
    <div>
        <label for="offset_time_to_display" class="block text-sm font-medium text-gray-700 mb-2">
            Time To <span class="text-red-500">*</span>
        </label>
        <div class="relative" data-offset-time-field="to">
            <input type="text" id="offset_time_to_display" value="{{ $offsetTimeDisplay($offsetTimeTo) }}"
                   placeholder="--:-- --" readonly autocomplete="off"
                   class="w-full px-4 py-3 pr-10 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 cursor-pointer bg-white">
            <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-gray-500" aria-hidden="true">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
            </span>
            <input type="hidden" name="offset_time_to" id="offset_time_to" value="{{ $offsetTimeTo }}">
            <div class="offset-time-picker hidden absolute z-30 mt-1 w-full rounded-lg border border-gray-200 bg-white shadow-lg" data-offset-picker></div>
        </div>
        @error('offset_time_to')
            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
        @enderror
    </div>
</div>
<p class="text-xs text-gray-500">
    Available time is 8:00 AM to 10:00 PM. Hours to Deduct:
    <strong id="offset-hours-preview">—</strong>
</p>
<p id="offset-time-window-error" class="hidden text-sm text-red-600"></p>
