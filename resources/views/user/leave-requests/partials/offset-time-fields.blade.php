@php
    $offsetTimeFrom = old('offset_time_from', $offsetTimeFrom ?? '');
    $offsetTimeTo = old('offset_time_to', $offsetTimeTo ?? '');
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
        <label for="offset_time_from" class="block text-sm font-medium text-gray-700 mb-2">
            Time From <span class="text-red-500">*</span>
        </label>
        <input type="time" name="offset_time_from" id="offset_time_from"
               value="{{ $offsetTimeFrom }}"
               min="08:00" max="22:00"
               class="w-full px-4 py-3 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
        @error('offset_time_from')
            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
        @enderror
    </div>
    <div>
        <label for="offset_time_to" class="block text-sm font-medium text-gray-700 mb-2">
            Time To <span class="text-red-500">*</span>
        </label>
        <input type="time" name="offset_time_to" id="offset_time_to"
               value="{{ $offsetTimeTo }}"
               min="08:00" max="22:00"
               class="w-full px-4 py-3 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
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
