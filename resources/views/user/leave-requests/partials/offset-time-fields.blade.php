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
<style>
    .offset-time-picker [data-offset-hour-list],
    .offset-time-picker [data-offset-minute-list] {
        max-height: 15.5rem;
        overflow-y: auto;
        scrollbar-width: thin;
        scrollbar-color: #c7d2fe transparent;
    }
    .offset-time-picker-columns {
        display: grid;
        grid-template-columns: 6.5rem minmax(0, 1fr);
    }
</style>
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
                   placeholder="Select time" readonly autocomplete="off" aria-haspopup="dialog" aria-expanded="false"
                   class="w-full px-4 py-3 pr-11 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 cursor-pointer bg-white text-gray-900">
            <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-indigo-500" aria-hidden="true">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
            </span>
            <input type="hidden" name="offset_time_from" id="offset_time_from" value="{{ $offsetTimeFrom }}">
            <div class="offset-time-picker hidden absolute left-0 right-0 z-40 mt-2 w-full overflow-hidden rounded-xl border border-gray-200 bg-white shadow-xl" data-offset-picker role="dialog" aria-label="Choose Time From">
                <div class="border-b border-gray-100 bg-slate-50 px-4 py-3">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wider text-gray-400">Time From</p>
                            <p class="mt-1 text-xs text-gray-500">Available 8:00 AM to 10:00 PM</p>
                        </div>
                        <p class="text-lg font-semibold tracking-tight text-gray-900" data-offset-picker-preview>--:-- --</p>
                    </div>
                </div>
                <div class="offset-time-picker-columns">
                    <div class="border-r border-gray-100 bg-slate-50">
                        <p class="px-3 pt-2 pb-1 text-xs font-semibold uppercase tracking-wider text-gray-400">Hour</p>
                        <div class="px-2 pb-2" data-offset-hour-list></div>
                    </div>
                    <div>
                        <p class="px-3 pt-2 pb-1 text-xs font-semibold uppercase tracking-wider text-gray-400">Minute</p>
                        <div class="grid grid-cols-6 gap-1 px-3 pb-3" data-offset-minute-list></div>
                    </div>
                </div>
                <div class="flex items-center justify-between border-t border-gray-100 bg-white px-3 py-2">
                    <p class="text-xs text-gray-500">From 8:00 AM</p>
                    <button type="button" data-offset-picker-done
                            class="inline-flex items-center rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-1">
                        Done
                    </button>
                </div>
            </div>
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
                   placeholder="Select time" readonly autocomplete="off" aria-haspopup="dialog" aria-expanded="false"
                   class="w-full px-4 py-3 pr-11 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 cursor-pointer bg-white text-gray-900">
            <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-indigo-500" aria-hidden="true">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
            </span>
            <input type="hidden" name="offset_time_to" id="offset_time_to" value="{{ $offsetTimeTo }}">
            <div class="offset-time-picker hidden absolute left-0 right-0 z-40 mt-2 w-full overflow-hidden rounded-xl border border-gray-200 bg-white shadow-xl" data-offset-picker role="dialog" aria-label="Choose Time To">
                <div class="border-b border-gray-100 bg-slate-50 px-4 py-3">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wider text-gray-400">Time To</p>
                            <p class="mt-1 text-xs text-gray-500">Available 8:00 AM to 10:00 PM</p>
                        </div>
                        <p class="text-lg font-semibold tracking-tight text-gray-900" data-offset-picker-preview>--:-- --</p>
                    </div>
                </div>
                <div class="offset-time-picker-columns">
                    <div class="border-r border-gray-100 bg-slate-50">
                        <p class="px-3 pt-2 pb-1 text-xs font-semibold uppercase tracking-wider text-gray-400">Hour</p>
                        <div class="px-2 pb-2" data-offset-hour-list></div>
                    </div>
                    <div>
                        <p class="px-3 pt-2 pb-1 text-xs font-semibold uppercase tracking-wider text-gray-400">Minute</p>
                        <div class="grid grid-cols-6 gap-1 px-3 pb-3" data-offset-minute-list></div>
                    </div>
                </div>
                <div class="flex items-center justify-between gap-2 border-t border-gray-100 bg-white px-3 py-2">
                    <p class="text-xs text-gray-500">Until 10:00 PM</p>
                    <button type="button" data-offset-picker-done
                            class="inline-flex shrink-0 items-center rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-1">
                        Done
                    </button>
                </div>
            </div>
        </div>
        @error('offset_time_to')
            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
        @enderror
    </div>
</div>
<div class="flex items-center justify-between rounded-lg border border-gray-200 bg-gray-50 px-4 py-3">
    <div>
        <p class="text-xs font-medium uppercase tracking-wider text-gray-400">Hours to Deduct</p>
        <p id="offset-hours-range" class="mt-0.5 text-xs text-gray-500">Select Time From and Time To</p>
    </div>
    <strong id="offset-hours-preview" class="text-base font-semibold text-gray-900">—</strong>
</div>
<p id="offset-time-window-error" class="hidden text-sm text-red-600"></p>
