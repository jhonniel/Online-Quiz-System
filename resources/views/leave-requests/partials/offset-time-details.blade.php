@php
    $offsetTimes = \App\Support\OffsetLeaveTimeRange::parseFromReason($leaveRequest->reason);
    $offsetHoursLabel = $leaveRequest->offsetHoursFormattedFromReason();
@endphp
@if($leaveRequest->type === 'offset')
    <div class="md:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-6">
        @if(!empty($offsetTimes['from']) && !empty($offsetTimes['to']))
            <div>
                <label class="block text-sm font-medium text-gray-500 mb-1">Time From</label>
                <p class="text-sm font-semibold text-gray-900">{{ \App\Support\OffsetLeaveTimeRange::displayLabel($offsetTimes['from']) }}</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-500 mb-1">Time To</label>
                <p class="text-sm font-semibold text-gray-900">{{ \App\Support\OffsetLeaveTimeRange::displayLabel($offsetTimes['to']) }}</p>
            </div>
        @endif
        <div>
            <label class="block text-sm font-medium text-gray-500 mb-1">Hours to Deduct</label>
            <p class="text-sm font-semibold text-gray-900">{{ $offsetHoursLabel }}</p>
        </div>
    </div>
@endif
