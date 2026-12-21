@extends('layouts.user')

@section('page-title', 'New Leave Request')

@section('content')
<x-user-page-shell fluid class="space-y-4 sm:space-y-5">
    <x-user-page-header title="New Leave Request" subtitle="Submit a new leave or work request">
        <x-slot:icon>
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
        </x-slot:icon>
        <x-slot:actions>
            <x-user-header-btn-secondary href="{{ url('/leave-requests') }}">
                <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                Back
            </x-user-header-btn-secondary>
        </x-slot:actions>
    </x-user-page-header>

    <x-user-dashboard-section title="Request details" description="Complete the form below. Required fields are marked." class="max-w-3xl mx-auto w-full">
                <form id="leave-request-form" action="{{ url('/leave-requests') }}" method="POST" enctype="multipart/form-data" class="space-y-6">
                    @csrf

                    @if($errors->any())
                    @php
                        $noBalanceMsg = 'No balance to file for that type of request.';
                        $otherErrors = array_filter($errors->all(), fn($err) => $err !== $noBalanceMsg && !str_contains((string)$err, 'No balance'));
                    @endphp
                    @if(count($otherErrors) > 0)
                    <div class="rounded-lg bg-red-50 border border-red-200 p-4">
                        <p class="text-sm font-medium text-red-800">The request could not be saved. Please fix the errors below and try again.</p>
                        <ul class="mt-2 list-disc list-inside text-sm text-red-700 space-y-1">
                            @foreach($otherErrors as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                    </div>
                    @endif
                    @endif

                    <!-- Request Type -->
                    <div>
                        <label for="type" class="block text-sm font-medium text-gray-700 mb-2">
                            Request Type <span class="text-red-500">*</span>
                        </label>
                        <select name="type" id="type" required
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            <option value="">Select Request Type</option>
                            @if(auth()->user()->role === 'student')
                                <option value="additional_time" {{ in_array(old('type'), ['additional_time', 'overtime'], true) ? 'selected' : '' }}>Additional Time</option>
                                <option value="absent" {{ old('type') == 'absent' ? 'selected' : '' }}>Absent</option>
                                <option value="other" {{ old('type') == 'other' ? 'selected' : '' }}>Other</option>
                            @else
                                <option value="vacation_leave" {{ old('type') == 'vacation_leave' ? 'selected' : '' }}>Vacation Leave</option>
                                <option value="sick_leave" {{ old('type') == 'sick_leave' ? 'selected' : '' }}>Sick Leave</option>
                                @foreach(\App\Support\ParentalLeave::availableTypesFor(auth()->user()) as $parentalType)
                                    <option value="{{ $parentalType }}" {{ old('type') == $parentalType ? 'selected' : '' }}>{{ \App\Support\ParentalLeave::label($parentalType) }}</option>
                                @endforeach
                                <option value="work_from_home" {{ old('type') == 'work_from_home' ? 'selected' : '' }}>Work From Home</option>
                                @if(auth()->user()->isStaffMember())
                                    <option value="travel" {{ old('type') == 'travel' ? 'selected' : '' }}>Travel</option>
                                @endif
                                <option value="absent" {{ old('type') == 'absent' ? 'selected' : '' }}>Absent</option>
                                <option value="overtime" {{ old('type') == 'overtime' ? 'selected' : '' }}>Overtime</option>
                                <option value="offset" {{ old('type') == 'offset' ? 'selected' : '' }}>Offset</option>
                                @if(\App\Support\LeaveCreditsConvertToCash::isEnabledFor(auth()->user()))
                                    <option value="leave_credits_convert_to_cash" {{ old('type') == 'leave_credits_convert_to_cash' ? 'selected' : '' }}>Leave Credits Convert to Cash</option>
                                @endif
                            @endif
                        </select>
                        @error('type')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                        @if(auth()->user()->role !== 'student')
                            <p id="travel-additional-time-notice"
                               class="mt-2 text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-md px-3 py-2 {{ old('type') === 'travel' ? '' : 'hidden' }}">
                                <strong>Travel</strong> will only record <strong>8 hours per day</strong>. If you have overtime, file it as a separate <strong>Overtime</strong> request and notify your supervisor or team lead.
                            </p>
                            <p id="parental-leave-notice"
                               class="mt-2 text-xs text-indigo-800 bg-indigo-50 border border-indigo-200 rounded-md px-3 py-2 hidden"></p>
                        @endif
                    </div>

                    <!-- Date Range -->
                    <div id="leave-date-range-section" class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label for="start_date" class="block text-sm font-medium text-gray-700 mb-2">
                                Start Date <span class="text-red-500">*</span>
                            </label>
                            <input type="date" name="start_date" id="start_date"
                                   value="{{ old('start_date') }}"
                                   required
                                   class="w-full px-4 py-3 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            @error('start_date')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                            <p id="advance-notice-hint" class="mt-1 text-xs text-amber-700 hidden">
                                Must be filed at least 24 hours before the effective date. Same-day / today requests are not allowed.
                            </p>
                            <p id="sick-leave-date-hint" class="mt-1 text-xs text-gray-500 hidden">
                                Sick Leave can be filed for past dates, today, or future dates.
                            </p>
                        </div>

                        <div>
                            <label for="end_date" class="block text-sm font-medium text-gray-700 mb-2">
                                End Date <span id="end-date-required-span" class="text-gray-400">(Optional)</span>
                            </label>
                            <input type="date" name="end_date" id="end_date"
                                   value="{{ old('end_date') }}"
                                   class="w-full px-4 py-3 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            <p id="end-date-hint" class="mt-1 text-xs text-gray-500">Leave blank for single day requests</p>
                            <p id="overtime-date-hint" class="mt-1 text-xs text-amber-700 hidden">
                                Additional Time dates must be from the last 7 days through today only (no future dates).
                            </p>
                            @error('end_date')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <!-- Leave Credits Convert to Cash (visible only when enabled for this employee) -->
                    <div id="convert-to-cash-section" class="space-y-4 hidden">
                        <div class="border-t border-gray-200 pt-4 mt-4">
                            <h2 class="text-sm font-semibold text-gray-900 mb-2">Leave Credits Convert to Cash</h2>
                            <p class="text-xs text-gray-500 mb-3">
                                Convert available leave credits to cash. No date range is required — enter how many credit days to convert. This still needs admin approval.
                            </p>
                        </div>
                        <div>
                            <label for="convert_days" class="block text-sm font-medium text-gray-700 mb-2">
                                Days to Convert <span class="text-red-500">*</span>
                            </label>
                            <input type="number" name="convert_days" id="convert_days"
                                   value="{{ old('convert_days') }}"
                                   min="0.5" max="365" step="0.5"
                                   placeholder="e.g. 1 or 2.5"
                                   class="w-full px-4 py-3 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            <p class="mt-1 text-xs text-gray-500">
                                Must not exceed your remaining leave credits
                                @if(isset($balances['leave_remaining']))
                                    ({{ rtrim(rtrim(number_format((float) $balances['leave_remaining'], 2, '.', ''), '0'), '.') }} day(s) available{{ ($balances['leave_pending'] ?? 0) > 0 ? '; '.rtrim(rtrim(number_format((float) $balances['leave_pending'], 2, '.', ''), '0'), '.').' day(s) on hold for pending requests' : '' }})
                                @endif.
                            </p>
                            @error('convert_days')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div id="overtime-specific-dates-container" class="hidden">
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            Select specific date(s) from your chosen range <span class="text-red-500">*</span>
                        </label>
                        <div id="overtime-specific-dates-wrap"
                             data-old-selected='@json(old("overtime_specific_dates", []))'
                             class="rounded-lg border border-gray-200 bg-gray-50 p-3 min-h-[3rem]">
                            <p class="text-xs text-gray-500">Pick Start Date and End Date above first (Additional Time only).</p>
                        </div>
                        <p class="mt-1 text-xs text-gray-500">
                            Additional Time filed within the past 7 days is eligible for approval.
                        </p>
                        @error('overtime_specific_dates')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                        @error('overtime_specific_dates.*')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    @include('user.leave-requests.partials.overtime-work-type-field', [
                        'visible' => old('type') === 'overtime',
                        'selected' => old('overtime_work_type'),
                        'selectedTravelLocationId' => old('travel_time_location_id'),
                        'travelTimeLocations' => $travelTimeLocations ?? collect(),
                    ])

                    <!-- Reason (label/required change to "Location of travel" when type = Travel) -->
                    <div id="reason-field">
                        <label for="reason" class="block text-sm font-medium text-gray-700 mb-2">
                            <span id="reason-label-text">Reason</span> <span id="reason-required-span" class="{{ auth()->user()->isSuperAdmin() ? 'text-gray-400' : 'text-red-500' }}">{{ auth()->user()->isSuperAdmin() ? '(Optional)' : '*' }}</span>
                        </label>
                        <textarea name="reason" id="reason" rows="4"
                                  placeholder="Please provide a reason for this request..."
                                  class="w-full px-4 py-3 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">{{ old('reason') }}</textarea>
                        <p class="mt-1 text-xs text-gray-500" id="reason-help">
                            Required for this request, except Maternity Leave, Paternity Leave, and Leave Credits Convert to Cash.
                        </p>
                        <p class="mt-1 text-xs text-gray-500 hidden" id="reason-travel-help">
                            Enter the location or destination of your travel.
                        </p>
                        @error('reason')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- Supporting Document (required Hubstaff screenshots for student Additional Time / employee Overtime; hidden for Travel) -->
                    <div id="supporting-section">
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            <span id="supporting-label-text">Supporting Document (e.g., Hubstaff screenshots)</span>
                            <span id="supporting-required-span" class="text-gray-400">(Optional)</span>
                        </label>
                        <input type="file" name="supporting_documents[]" id="supporting_documents_input" accept=".pdf,.jpg,.jpeg,.png" multiple
                               class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100">
                        <p id="supporting-help" class="mt-1 text-xs text-gray-500">Optional, upload up to 5 files (PDF/JPG/PNG), 5MB max per file.</p>
                        @error('supporting_documents')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                        @error('supporting_documents.*')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- Additional Time / Overtime details (students: Additional Time only) -->
                    <div id="overtime-section" class="space-y-4 hidden">
                        <div class="border-t border-gray-200 pt-4 mt-4">
                            <h2 class="text-sm font-semibold text-gray-900 mb-2" id="structured-hours-section-title">Additional Time Details</h2>
                            <p class="text-xs text-gray-500 mb-3" id="structured-hours-section-help">
                                @if(auth()->user()->role === 'student')
                                    When requesting <strong>Additional Time</strong>, provide the total hours, the dates covered,
                                    list the tasks (e.g., ClickUp links) completed during that time, and upload <strong>Hubstaff screenshot(s)</strong> (required).
                                    When approved, these hours are added to your DTR and count toward your required training hours.
                                @else
                                    When requesting <strong>Overtime</strong>, provide the total hours, dates covered, and tasks (e.g., ClickUp links) completed during that time.
                                @endif
                            </p>
                        </div>

                        <div>
                            <label for="overtime_hours" class="block text-sm font-medium text-gray-700 mb-2" id="structured-hours-input-label">
                                Total Additional Time Hours (HH:MM) <span class="text-red-500">*</span>
                            </label>
                            <input type="text" name="overtime_hours" id="overtime_hours"
                                   value="{{ old('overtime_hours') }}"
                                   placeholder="01:20"
                                   class="time-input w-full px-4 py-3 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            <input type="hidden" name="overtime_hours_gross" id="overtime_hours_gross" value="{{ old('overtime_hours_gross', old('overtime_hours')) }}">
                            <p class="mt-1 text-xs text-gray-500" id="overtime-hours-help">
                                Enter the total time in <strong>HH:MM</strong> (e.g., 01:00, 02:30). No AM/PM.
                            </p>
                            <p class="mt-1 text-xs text-indigo-700 hidden" id="overtime-travel-deduction-note"></p>
                            @error('overtime_hours')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- Overtime Tasks / ClickUp Link -->
                        <div id="overtime-tasks-field">
                            <label for="overtime_tasks" class="block text-sm font-medium text-gray-700 mb-2">
                                Tasks / ClickUp Links <span class="text-red-500" id="overtime-tasks-required-span">*</span>
                            </label>
                            <textarea name="overtime_tasks" id="overtime_tasks" rows="4"
                                      placeholder="https://app.clickup.com/... (URLs only; add more on separate lines or separated by spaces)"
                                      class="w-full px-4 py-3 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">{{ old('overtime_tasks') }}</textarea>
                            @error('overtime_tasks')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <!-- Travel Details (visible only when Request Type = Travel, employees only) -->
                    @if(auth()->user()->isStaffMember())
                    <div id="travel-section" class="space-y-4 hidden">
                        <div class="border-t border-gray-200 pt-4 mt-4">
                            <h2 class="text-sm font-semibold text-gray-900 mb-2">Travel Details</h2>
                            <p class="text-xs text-gray-500 mb-3">
                                Travel requests are subject to approval. Upon approval, hours are added to your DTR. Past dates are allowed.
                            </p>
                            <p class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-md px-3 py-2 mb-3">
                                <strong>Note:</strong> Only travel <strong>outside Davao</strong> will be approved for this request.
                            </p>
                            <p class="text-xs text-gray-600 mb-3">
                                You can only file TRAVEL for <strong>today or past dates</strong>. Travel for future dates can only be filed by your team lead or supervisor.
                            </p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Hours per Day <span class="text-gray-400">(Default 8:00)</span>
                            </label>
                            <input type="hidden" name="travel_hours" value="8">
                            <div class="w-full px-4 py-3 border border-gray-200 rounded-lg bg-gray-50 text-sm font-medium text-gray-900" aria-hidden="true">
                                8
                            </div>
                            <p class="mt-1 text-xs text-gray-500">Fixed at 8 hours per day for travel requests (shown for reference only).</p>
                            @error('travel_hours')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                    @endif

                    <!-- Offset Details (visible only when Request Type = Offset) -->
                    <div id="offset-section" class="space-y-4 hidden">
                        <div class="border-t border-gray-200 pt-4 mt-4">
                            <h2 class="text-sm font-semibold text-gray-900 mb-2">Offset Details</h2>
                            <p class="text-xs text-gray-500 mb-3">
                                When requesting <strong>Offset</strong>, you can specify custom hours to be deducted from your overtime balance.
                                If not specified, it will automatically calculate based on duration (1 day = 08:00).
                            </p>
                        </div>

                        <!-- Offset Hours (Optional) -->
                        <div>
                            <label for="offset_hours" class="block text-sm font-medium text-gray-700 mb-2">
                                Hours to Deduct (HH:MM) <span class="text-gray-400">(Optional)</span>
                            </label>
                            <input type="text" name="offset_hours" id="offset_hours"
                                   value="{{ old('offset_hours') }}"
                                   placeholder="08:00"
                                   class="time-input w-full px-4 py-3 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            <p class="mt-1 text-xs text-gray-500">
                                Enter custom hours to deduct in <strong>HH:MM</strong> format (e.g., 08:00, 04:30).
                                If left blank, it will automatically calculate as <strong>1 day = 08:00</strong> based on your request duration.
                            </p>
                            @error('offset_hours')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <!-- Work From Home Details (visible only when Request Type = Work From Home) -->
                    <div id="wfh-section" class="space-y-4 hidden">
                        <div class="border-t border-gray-200 pt-4 mt-4">
                            <h2 class="text-sm font-semibold text-gray-900 mb-2">Work From Home Details</h2>
                            <p class="text-xs text-amber-700 mb-2">Must be filed at least 24 hours in advance. Same-day / today requests are not allowed.</p>
                        </div>

                        <!-- Work Mode -->
                        <div>
                            <label for="wfh_mode" class="block text-sm font-medium text-gray-700 mb-2">
                                Work Mode <span class="text-red-500">*</span>
                            </label>
                            <select name="wfh_mode" id="wfh_mode"
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                                <option value="">Select Mode</option>
                                <option value="working_remotely" {{ old('wfh_mode') == 'working_remotely' ? 'selected' : '' }}>
                                    Working remotely
                                </option>
                                <option value="request_to_be_excused" {{ old('wfh_mode') == 'request_to_be_excused' ? 'selected' : '' }}>
                                    Request to be excused
                                </option>
                            </select>
                            @error('wfh_mode')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- Remote Address -->
                        <div>
                            <label for="wfh_address" class="block text-sm font-medium text-gray-700 mb-2">
                                Remote Address <span class="text-red-500">*</span>
                            </label>
                            <input type="text" name="wfh_address" id="wfh_address"
                                   value="{{ old('wfh_address') }}"
                                   placeholder="e.g., Home address or remote work location"
                                   class="w-full px-4 py-3 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            @error('wfh_address')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <!-- Work From Home Tasks / ClickUp Link -->
                        <div>
                            <label for="wfh_tasks" class="block text-sm font-medium text-gray-700 mb-2">
                                Tasks / ClickUp Links <span class="text-red-500">*</span>
                            </label>
                            <textarea name="wfh_tasks" id="wfh_tasks" rows="4"
                                      placeholder="https://app.clickup.com/... (URLs only; add more on separate lines or separated by spaces)"
                                      class="w-full px-4 py-3 border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">{{ old('wfh_tasks') }}</textarea>
                            @error('wfh_tasks')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <!-- Form Actions -->
                    <input type="hidden" name="travel_time_terms_agreed" id="travel_time_terms_agreed" value="{{ old('travel_time_terms_agreed', '0') }}">
                    <div class="flex items-center justify-end space-x-3 pt-6 border-t border-gray-200">
                        <a href="{{ url('/leave-requests') }}"
                           class="inline-flex items-center px-6 py-3 border border-gray-300 text-sm font-medium rounded-lg text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition duration-200">
                            Cancel
                        </a>
                        <button type="submit" id="submit-btn"
                                class="inline-flex items-center px-6 py-3 border border-transparent text-sm font-medium rounded-lg shadow-sm text-white bg-gradient-to-r from-indigo-600 to-indigo-700 hover:from-indigo-700 hover:to-indigo-800 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition duration-200 disabled:opacity-50 disabled:cursor-not-allowed">
                            <svg id="submit-icon" class="h-5 w-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                            </svg>
                            <span id="submit-text">Submit Request</span>
                        </button>
                    </div>
                </form>
    </x-user-dashboard-section>
</x-user-page-shell>

@php
    $noBalanceModalMessage = $errors->has('type') ? $errors->first('type') : null;
    $showNoBalanceModalOnLoad = ($showNoBalanceModalOnLoad ?? false)
        || ($noBalanceModalMessage && (
            str_contains($noBalanceModalMessage, 'No balance')
            || str_contains($noBalanceModalMessage, 'Work From Home balance')
            || str_contains($noBalanceModalMessage, 'do not have any Work From Home balance')
        ));
@endphp
@if((isset($balances) && $balances) || $showNoBalanceModalOnLoad)
<div id="no-balance-modal" class="user-portal-modal user-portal-modal--page hidden" aria-modal="true" role="dialog" onclick="if (event.target === this) closeNoBalanceModal();">
    <div class="user-portal-modal__backdrop" aria-hidden="true"></div>
    <div class="user-portal-modal__dialog" onclick="event.stopPropagation();">
        <div class="user-portal-modal__panel">
            <div class="user-portal-modal__header text-center">
                <div class="user-portal-modal__icon mx-auto mb-2 flex h-11 w-11 items-center justify-center rounded-full bg-amber-100">
                    <svg class="h-6 w-6 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                    </svg>
                </div>
                <h3 class="user-portal-modal__title">No balance for this request type</h3>
            </div>
            <div class="user-portal-modal__body text-center">
                <p id="no-balance-modal-message" class="text-sm text-gray-600">
                    @if($noBalanceModalMessage)
                        {{ $noBalanceModalMessage }}
                    @else
                        You have no remaining balance for the selected request type. Choose another type or contact HR if your balance should be updated.
                    @endif
                </p>
            </div>
            <div class="user-portal-modal__footer !justify-center">
                <button type="button" onclick="closeNoBalanceModal()"
                        class="user-portal-modal__btn user-portal-modal__btn--primary w-full sm:w-auto">
                    OK
                </button>
            </div>
        </div>
    </div>
</div>
@endif

@include('user.leave-requests.partials.travel-time-agreement-modal')

<div id="leave-request-page-data" data-show-no-balance="{{ ($showNoBalanceModalOnLoad ?? false) ? '1' : '0' }}" hidden></div>
<script id="leave-request-balances-json" type="application/json">{!! json_encode($balances ?? null) !!}</script>
<script>
    window.showNoBalanceModalOnLoad =
        (document.getElementById('leave-request-page-data')?.dataset.showNoBalance === '1');
    const startDateInput = document.getElementById('start_date');
    const endDateInput = document.getElementById('end_date');
    const typeSelect = document.getElementById('type');
    const overtimeSection = document.getElementById('overtime-section');
    const wfhSection = document.getElementById('wfh-section');
    const offsetSection = document.getElementById('offset-section');
    const travelSection = document.getElementById('travel-section');
    const travelAdditionalTimeNotice = document.getElementById('travel-additional-time-notice');
    const isStudent = @json(auth()->user()->role === 'student');
    const reasonOptionalTypes = @json(\App\Support\LeaveRequestReasonRequirement::optionalTypes());
    const canBypassReasonRequirement = @json(auth()->user()->isSuperAdmin());
    function isReasonRequiredForType(type) {
        if (canBypassReasonRequirement || !type) {
            return false;
        }
        return !reasonOptionalTypes.includes(type);
    }
    function syncReasonRequiredUi(type) {
        const required = isReasonRequiredForType(type);
        const reasonRequiredSpan = document.getElementById('reason-required-span');
        const reasonInput = document.getElementById('reason');
        if (reasonRequiredSpan) {
            if (required) {
                reasonRequiredSpan.classList.remove('text-gray-400');
                reasonRequiredSpan.classList.add('text-red-500');
                reasonRequiredSpan.textContent = '*';
            } else {
                reasonRequiredSpan.classList.add('text-gray-400');
                reasonRequiredSpan.classList.remove('text-red-500');
                reasonRequiredSpan.textContent = '(Optional)';
            }
        }
        if (reasonInput) {
            reasonInput.required = required;
        }
        return required;
    }
    const overtimeSpecificDatesContainer = document.getElementById('overtime-specific-dates-container');
    const overtimeSpecificDatesWrap = document.getElementById('overtime-specific-dates-wrap');
    const overtimeWorkTypeField = document.getElementById('overtime-work-type-field');
    const overtimeTravelLocationField = document.getElementById('overtime-travel-location-field');
    const travelTimeLocationSelect = document.getElementById('travel_time_location_id');
    const overtimeHoursInput = document.getElementById('overtime_hours');
    const overtimeHoursGrossInput = document.getElementById('overtime_hours_gross');
    const overtimeTravelDeductionNote = document.getElementById('overtime-travel-deduction-note');
    const overtimeTasksField = document.getElementById('overtime-tasks-field');
    const overtimeTasksInput = document.getElementById('overtime_tasks');
    const supportingSection = document.getElementById('supporting-section');
    const supportingRequiredSpan = document.getElementById('supporting-required-span');
    const supportingHelp = document.getElementById('supporting-help');
    const supportingInput = document.getElementById('supporting_documents_input');
    const submitBtn = document.getElementById('submit-btn');
    const noBalanceModal = document.getElementById('no-balance-modal');
    const leaveDateBounds = {
        today: @json(now()->toDateString()),
        tomorrow: @json(now()->addDay()->toDateString()),
        overtimeMin: @json(now()->subDays(7)->toDateString()),
        overtimeTravelMin: @json(now()->subDays(30)->toDateString()),
        overtimeMax: @json(\App\Models\LeaveRequest::latestOvertimeFilingDate('overtime', auth()->user())->toDateString()),
    };
    const today = leaveDateBounds.today;
    const tomorrow = leaveDateBounds.tomorrow;
    const advanceNoticeExemptTypes = @json(\App\Support\LeaveRequestAdvanceNotice::exemptTypes());
    const pastDateLeaveTypes = @json(\App\Support\LeaveRequestAdvanceNotice::pastDateTypes());
    const canBypassAdvanceNotice = @json(\App\Support\LeaveRequestAdvanceNotice::filerCanBypass(auth()->user()));
    function requiresAdvanceNotice(type) {
        if (canBypassAdvanceNotice) return false;
        return !!type && !advanceNoticeExemptTypes.includes(type);
    }
    function allowsPastLeaveDates(type) {
        return pastDateLeaveTypes.includes(type);
    }
    function syncAdvanceNoticeHint() {
        const hint = document.getElementById('advance-notice-hint');
        if (hint) {
            hint.classList.toggle('hidden', !requiresAdvanceNotice(typeSelect.value));
        }
        const sickHint = document.getElementById('sick-leave-date-hint');
        if (sickHint) {
            sickHint.classList.toggle('hidden', !allowsPastLeaveDates(typeSelect.value));
        }
    }
    const endDateRequiredSpan = document.getElementById('end-date-required-span');
    const endDateHint = document.getElementById('end-date-hint');
    const overtimeDateHint = document.getElementById('overtime-date-hint');

    function isStructuredHoursType(type) {
        return type === 'overtime' || (isStudent && type === 'additional_time');
    }

    // Maternity / Paternity Leave: day limit per request + required proof document(s).
    const parentalLeaveRules = @json(\App\Support\ParentalLeave::rulesForForm());
    const parentalLeaveNotice = document.getElementById('parental-leave-notice');

    function isParentalLeaveType(type) {
        return Object.prototype.hasOwnProperty.call(parentalLeaveRules, type);
    }

    function addDaysToDateString(dateString, days) {
        const date = new Date(dateString + 'T00:00:00');
        if (Number.isNaN(date.getTime())) return '';
        date.setDate(date.getDate() + days);
        const y = date.getFullYear();
        const m = String(date.getMonth() + 1).padStart(2, '0');
        const d = String(date.getDate()).padStart(2, '0');
        return `${y}-${m}-${d}`;
    }

    // Last allowed leave day: calendar days, or working days only (Mon-Fri) when the rule says so.
    function parentalLeaveMaxEndDate() {
        const rule = parentalLeaveRules[typeSelect.value];
        if (!rule || !startDateInput?.value) return '';
        if (!rule.weekdaysOnly) {
            return addDaysToDateString(startDateInput.value, rule.maxDays - 1);
        }

        const date = new Date(startDateInput.value + 'T00:00:00');
        if (Number.isNaN(date.getTime())) return '';
        let remaining = rule.maxDays;
        while (true) {
            const weekday = date.getDay();
            if (weekday !== 0 && weekday !== 6 && --remaining === 0) break;
            date.setDate(date.getDate() + 1);
        }
        return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
    }

    function parentalLeaveDaysLabel(rule) {
        return rule.weekdaysOnly
            ? `${rule.maxDays} working days (Monday to Friday; weekends are not counted)`
            : `${rule.maxDays} days`;
    }

    function updateParentalLeaveNotice() {
        if (!parentalLeaveNotice) return;
        const rule = parentalLeaveRules[typeSelect.value];
        if (!rule) {
            parentalLeaveNotice.classList.add('hidden');
            parentalLeaveNotice.textContent = '';
            return;
        }
        parentalLeaveNotice.textContent = rule.autoEndDate
            ? `${rule.label} runs for ${parentalLeaveDaysLabel(rule)}. Only the start date is needed; the end date is set automatically. ${rule.help}`
            : `${rule.label} is limited to ${parentalLeaveDaysLabel(rule)} per request. ${rule.help}`;
        parentalLeaveNotice.classList.remove('hidden');
    }

    // Maternity / Paternity Leave: only the start date is entered; the end date is always the full 105 / 7 days (inclusive).
    const endDateDefaultHintText = 'Leave blank for single day requests';
    const autoEndDateClasses = ['bg-gray-50', 'text-gray-700', 'cursor-not-allowed'];
    let parentalEndDateAutoFilled = false;

    function hasAutoParentalEndDate() {
        const rule = parentalLeaveRules[typeSelect.value];
        return !!(rule && rule.autoEndDate);
    }

    // Lock the end date and fill it from the start date (runs after the per-type date rules).
    function applyAutoParentalEndDate() {
        if (!endDateInput || !hasAutoParentalEndDate()) return;
        const rule = parentalLeaveRules[typeSelect.value];
        const span = document.getElementById('end-date-required-span');
        const hint = document.getElementById('end-date-hint');

        endDateInput.readOnly = true;
        autoEndDateClasses.forEach((c) => endDateInput.classList.add(c));
        endDateInput.value = parentalLeaveMaxEndDate();
        parentalEndDateAutoFilled = true;
        if (span) span.textContent = '(Automatic)';
        if (hint) hint.textContent = `Set automatically: ${rule.maxDays} ${rule.weekdaysOnly ? 'working days (Mon-Fri)' : 'days'} counted from the start date.`;
    }

    // Switching to another request type: unlock the end date and drop the automatic range.
    function releaseAutoParentalEndDate() {
        if (!endDateInput || !parentalEndDateAutoFilled || hasAutoParentalEndDate()) return;
        const hint = document.getElementById('end-date-hint');

        endDateInput.readOnly = false;
        autoEndDateClasses.forEach((c) => endDateInput.classList.remove(c));
        endDateInput.value = '';
        parentalEndDateAutoFilled = false;
        if (hint) hint.textContent = endDateDefaultHintText;
    }

    function getOvertimeLookbackDays() {
        if (typeSelect.value === 'overtime' && getSelectedOvertimeWorkType() === 'travel_time') {
            return 30;
        }
        return 7;
    }

    function getOvertimeMinDate() {
        return getOvertimeLookbackDays() === 30
            ? leaveDateBounds.overtimeTravelMin
            : leaveDateBounds.overtimeMin;
    }

    function getOvertimeMaxDate() {
        return typeSelect.value === 'overtime' ? leaveDateBounds.overtimeMax : leaveDateBounds.today;
    }

    function getOvertimeDateHintText() {
        const days = getOvertimeLookbackDays();
        const allowsFuture = getOvertimeMaxDate() > leaveDateBounds.today;
        const label = typeSelect.value === 'overtime' && getSelectedOvertimeWorkType() === 'travel_time'
            ? 'Travel Time overtime'
            : (typeSelect.value === 'overtime' ? 'Overtime' : 'Additional Time');
        if (allowsFuture) {
            return `${label} dates can be from the last ${days} days up to ${getOvertimeMaxDate()} (future dates allowed for admin access).`;
        }
        return `${label} dates must be from the last ${days} days through today only (no future dates).`;
    }

    function updateOvertimeDateRangeRules() {
        if (!isStructuredHoursType(typeSelect.value)) {
            return;
        }

        const minD = getOvertimeMinDate();
        if (startDateInput) {
            startDateInput.setAttribute('min', minD);
            startDateInput.setAttribute('max', getOvertimeMaxDate());
        }
        if (endDateInput) {
            endDateInput.setAttribute('max', getOvertimeMaxDate());
        }
        if (overtimeDateHint) {
            overtimeDateHint.textContent = getOvertimeDateHintText();
        }
        clampOvertimeDateInputs();
        syncEndDateMin();
        renderOvertimeSpecificDates();
    }

    function clampOvertimeDateInputs() {
        if (!startDateInput) return;
        const minD = getOvertimeMinDate();
        const maxD = getOvertimeMaxDate();
        if (startDateInput.value) {
            if (startDateInput.value > maxD) startDateInput.value = maxD;
            if (startDateInput.value < minD) startDateInput.value = minD;
        }
        if (endDateInput && endDateInput.value) {
            if (endDateInput.value > maxD) endDateInput.value = maxD;
            if (endDateInput.value < minD) endDateInput.value = minD;
            if (startDateInput.value && endDateInput.value < startDateInput.value) {
                endDateInput.value = startDateInput.value;
            }
        }
    }

    const balances = JSON.parse(document.getElementById('leave-request-balances-json').textContent || 'null');
    const balanceCheckTypes = ['vacation_leave', 'sick_leave', 'offset', 'work_from_home', 'leave_credits_convert_to_cash'];
    const dateRangeSection = document.getElementById('leave-date-range-section');
    const convertToCashSection = document.getElementById('convert-to-cash-section');
    const convertDaysInput = document.getElementById('convert_days');
    @if(isset($balances['work_from_home']))
    const wfhBalanceUrl = @json(route('user.leave-requests.wfh-balance'));

    async function refreshWfhBalance() {
        if (typeSelect.value !== 'work_from_home' || !startDateInput?.value) {
            return;
        }

        try {
            const params = new URLSearchParams({ start_date: startDateInput.value });
            const response = await fetch(`${wfhBalanceUrl}?${params.toString()}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok) {
                return;
            }

            const data = await response.json();
            if (balances) {
                balances.work_from_home = data;
                // "available" already excludes days held by pending WFH requests.
                balances.work_from_home_remaining = data.available ?? data.remaining;
            }

            updateNoBalancePrompt();
        } catch (error) {
            // ignore network errors for balance preview
        }
    }
    @endif
    const offsetHoursInput = document.getElementById('offset_hours');
    function parseHoursValue(val) {
        if (val === null || val === undefined) return 0;
        if (typeof val === 'number') return Number.isFinite(val) ? val : 0;
        const txt = String(val).trim();
        const m = txt.match(/^(\d{1,3}):(\d{2})$/);
        if (m) return parseInt(m[1], 10) + (parseInt(m[2], 10) / 60);
        const n = Number(txt);
        return Number.isFinite(n) ? n : 0;
    }
    function hasNoBalanceForType(type) {
        if (!balances || !balanceCheckTypes.includes(type)) return false;
        if (type === 'vacation_leave' || type === 'sick_leave' || type === 'leave_credits_convert_to_cash') {
            return (balances.leave_remaining || 0) <= 0;
        }
        if (type === 'work_from_home') {
            const remaining = parseFloat(balances.work_from_home_remaining ?? balances.work_from_home?.available ?? balances.work_from_home?.remaining ?? 0);
            if (remaining <= 0) {
                return true;
            }
            const start = startDateInput?.value;
            const end = endDateInput?.value || start;
            if (!start) {
                return false;
            }
            const startDate = new Date(start + 'T00:00:00');
            const endDate = new Date(end + 'T00:00:00');
            const daysRequested = Math.floor((endDate - startDate) / (24 * 3600 * 1000)) + 1;
            return daysRequested > remaining;
        }
        if (type === 'offset') {
            const overtimeBal = parseHoursValue(balances.overtime_hours);
            if (overtimeBal <= 0) return true;

            // Requested offset hours:
            // - if Hours to Deduct is provided, use that (HH:MM)
            // - else fall back to duration days * 8 hours
            let requestedHours = 0;
            const txt = (offsetHoursInput?.value || '').trim();
            if (txt) {
                const m = txt.match(/^(\d{1,3}):(\d{2})$/);
                if (!m) return false; // incomplete/invalid input: don't show "no balance" modal
                requestedHours = parseInt(m[1], 10) + (parseInt(m[2], 10) / 60);
            } else {
                const s = startDateInput?.value;
                const e = endDateInput?.value || s;
                if (!s) return false;
                const start = new Date(s + 'T00:00:00');
                const end = new Date(e + 'T00:00:00');
                const days = Math.floor((end - start) / (24 * 3600 * 1000)) + 1;
                requestedHours = Math.max(1, days) * 8;
            }

            return requestedHours > overtimeBal;
        }
        return false;
    }
    function closeNoBalanceModal() {
        if (noBalanceModal) noBalanceModal.classList.add('hidden');
    }
    // Pending requests hold their share of a balance until they are approved, rejected or deleted.
    function formatHoursAsHhMm(hours) {
        const minutes = Math.round(Math.max(hours, 0) * 60);
        return `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;
    }
    function noBalanceMessageForType(type) {
        if (type === 'work_from_home') {
            const month = balances?.work_from_home?.month_label ?? 'this month';
            const remaining = parseFloat(balances?.work_from_home_remaining ?? balances?.work_from_home?.available ?? balances?.work_from_home?.remaining ?? 0);
            const wfhPending = parseFloat(balances?.work_from_home?.pending ?? 0);
            const wfhPendingNote = wfhPending > 0
                ? ` ${wfhPending} day(s) are on hold for your pending Work From Home request(s).`
                : '';
            if (remaining <= 0) {
                const carryover = parseFloat(balances?.work_from_home?.carryover_debt ?? 0);
                const carryoverNote = carryover > 0
                    ? ` This includes ${carryover} day(s) carried over from admin-filed Work From Home in the previous month.`
                    : '';
                return `No balance: You do not have any Work From Home balance remaining for ${month}.${wfhPendingNote}${carryoverNote} Contact an administrator if you need additional WFH days.`;
            }
            const start = startDateInput?.value;
            const end = endDateInput?.value || start;
            if (start) {
                const startDate = new Date(start + 'T00:00:00');
                const endDate = new Date(end + 'T00:00:00');
                const daysRequested = Math.floor((endDate - startDate) / (24 * 3600 * 1000)) + 1;
                if (daysRequested > remaining) {
                    const dayLabel = remaining === 1 ? 'day' : 'days';
                    const needLabel = daysRequested === 1 ? 'day' : 'days';
                    return `Work From Home is limited to 2 days per month. You have ${remaining} ${dayLabel} remaining for ${month}, but this request needs ${daysRequested} ${needLabel}.${wfhPendingNote}`;
                }
            }
        }
        const leavePending = parseFloat(balances?.leave_pending ?? 0);
        const leavePendingNote = leavePending > 0
            ? ` ${leavePending} day(s) of your Leave Credits are on hold for your pending request(s).`
            : '';
        if (type === 'vacation_leave' || type === 'sick_leave') {
            return `No balance: You do not have any Leave Credits balance remaining to file this request.${leavePendingNote}`;
        }
        if (type === 'offset') {
            const offsetPending = parseHoursValue(balances?.overtime_pending_hours);
            const offsetPendingNote = offsetPending > 0
                ? ` ${formatHoursAsHhMm(offsetPending)} hour(s) of your overtime balance are on hold for your pending Offset request(s).`
                : '';
            return `No balance: You do not have enough overtime balance to file this offset request.${offsetPendingNote}`;
        }
        return `No balance: You do not have remaining balance for the selected request type.${type === 'leave_credits_convert_to_cash' ? leavePendingNote : ''}`;
    }

    function updateNoBalancePrompt() {
        const type = typeSelect.value;
        const noBalance = type && hasNoBalanceForType(type);
        const messageEl = document.getElementById('no-balance-modal-message');
        if (noBalanceModal) {
            if (noBalance) {
                noBalanceModal.classList.remove('hidden');
                if (messageEl) {
                    messageEl.textContent = noBalanceMessageForType(type);
                }
            } else {
                noBalanceModal.classList.add('hidden');
            }
        }
        if (submitBtn) submitBtn.disabled = !!noBalance;
    }

    function renderOvertimeSpecificDates() {
        if (!overtimeSpecificDatesWrap) return;
        if (!isStructuredHoursType(typeSelect.value)) {
            overtimeSpecificDatesWrap.innerHTML = '<p class="text-xs text-gray-500">Visible only when Request Type is Additional Time.</p>';
            return;
        }

        const start = startDateInput.value;
        let end = endDateInput.value || start;
        if (end > getOvertimeMaxDate()) {
            end = getOvertimeMaxDate();
        }
        if (!start || !end) {
            overtimeSpecificDatesWrap.innerHTML = '<p class="text-xs text-gray-500">Pick Start Date and End Date first.</p>';
            return;
        }

        const startDate = new Date(start + 'T00:00:00');
        const endDate = new Date(end + 'T00:00:00');
        if (Number.isNaN(startDate.getTime()) || Number.isNaN(endDate.getTime()) || endDate < startDate) {
            overtimeSpecificDatesWrap.innerHTML = '<p class="text-xs text-red-600">Invalid date range. End Date must be same or after Start Date.</p>';
            return;
        }

        const currentChecked = Array.from(
            overtimeSpecificDatesWrap.querySelectorAll('input[name="overtime_specific_dates[]"]:checked')
        ).map((el) => el.value);
        const oldSelected = (() => {
            try {
                return JSON.parse(overtimeSpecificDatesWrap.dataset.oldSelected || '[]');
            } catch (e) {
                return [];
            }
        })();
        const selectedSet = new Set(currentChecked.length ? currentChecked : oldSelected);

        const rows = [];
        let cursor = new Date(startDate);
        while (cursor <= endDate) {
            const y = cursor.getFullYear();
            const m = String(cursor.getMonth() + 1).padStart(2, '0');
            const d = String(cursor.getDate()).padStart(2, '0');
            const value = `${y}-${m}-${d}`;
            if (value > getOvertimeMaxDate() || value < getOvertimeMinDate()) {
                cursor.setDate(cursor.getDate() + 1);
                continue;
            }
            rows.push(`
                <label class="inline-flex items-center gap-2 text-sm text-gray-700 mr-4 mb-2">
                    <input type="checkbox" name="overtime_specific_dates[]" value="${value}" ${selectedSet.has(value) ? 'checked' : ''} class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    <span>${value}</span>
                </label>
            `);
            cursor.setDate(cursor.getDate() + 1);
        }

        overtimeSpecificDatesWrap.innerHTML = rows.length > 0
            ? `<div class="flex flex-wrap">${rows.join('')}</div>`
            : '<p class="text-xs text-gray-500">No selectable dates in range.</p>';
    }

    // Auto-set end_date min/max when relevant
    function syncEndDateMin() {
        if (!endDateInput) return;
        const startDate = startDateInput.value;
        if (typeSelect.value === 'travel') {
            endDateInput.removeAttribute('min');
            endDateInput.setAttribute('max', today);
        } else if (isStructuredHoursType(typeSelect.value)) {
            const endMin = startDate && startDate >= getOvertimeMinDate()
                ? startDate
                : getOvertimeMinDate();
            endDateInput.min = endMin;
            endDateInput.setAttribute('max', getOvertimeMaxDate());
        } else if (allowsPastLeaveDates(typeSelect.value)) {
            if (startDate) {
                endDateInput.min = startDate;
            } else {
                endDateInput.removeAttribute('min');
            }
            endDateInput.removeAttribute('max');
        } else if (isParentalLeaveType(typeSelect.value)) {
            // Past dates allowed; end date cannot go past the allowed number of days.
            const maxEnd = parentalLeaveMaxEndDate();
            if (startDate) {
                endDateInput.min = startDate;
            } else {
                endDateInput.removeAttribute('min');
            }
            if (maxEnd) {
                endDateInput.setAttribute('max', maxEnd);
                if (endDateInput.value && endDateInput.value > maxEnd) {
                    endDateInput.value = maxEnd;
                }
            } else {
                endDateInput.removeAttribute('max');
            }
        } else if (requiresAdvanceNotice(typeSelect.value)) {
            const advanceMin = startDate && startDate >= tomorrow ? startDate : tomorrow;
            endDateInput.min = advanceMin;
            endDateInput.removeAttribute('max');
        } else if (startDate) {
            endDateInput.min = startDate;
            endDateInput.removeAttribute('max');
        } else if (canBypassAdvanceNotice) {
            endDateInput.removeAttribute('min');
            endDateInput.removeAttribute('max');
        } else {
            endDateInput.min = today;
            endDateInput.removeAttribute('max');
        }
    }

    startDateInput.addEventListener('change', function() {
        if (!endDateInput.value || isParentalLeaveType(typeSelect.value)) {
            syncEndDateMin();
        }
        applyAutoParentalEndDate();
        renderOvertimeSpecificDates();
        updateNoBalancePrompt();
    });

    endDateInput.addEventListener('focus', syncEndDateMin);
    endDateInput.addEventListener('change', renderOvertimeSpecificDates);

    function updateRequestTypeSections() {
        releaseAutoParentalEndDate();
        syncAdvanceNoticeHint();

        if (typeSelect.value === 'travel') {
            // Travel: only today or past (no future dates for employees)
            startDateInput.removeAttribute('min');
            startDateInput.setAttribute('max', today);
            if (endDateInput) {
                endDateInput.setAttribute('max', today);
                endDateInput.required = false;
            }
            if (overtimeDateHint) overtimeDateHint.classList.add('hidden');
            if (endDateHint) endDateHint.classList.remove('hidden');
            if (endDateRequiredSpan) {
                endDateRequiredSpan.classList.add('text-gray-400');
                endDateRequiredSpan.classList.remove('text-red-500');
                endDateRequiredSpan.textContent = '(Optional)';
            }
        } else if (isStructuredHoursType(typeSelect.value)) {
            updateOvertimeDateRangeRules();
            if (endDateInput) {
                endDateInput.required = true;
                endDateInput.disabled = false;
            }
            if (overtimeDateHint) overtimeDateHint.classList.remove('hidden');
            if (endDateHint) endDateHint.classList.add('hidden');
            if (endDateRequiredSpan) {
                endDateRequiredSpan.classList.remove('text-gray-400');
                endDateRequiredSpan.classList.add('text-red-500');
                endDateRequiredSpan.textContent = '*';
            }
        } else if (isParentalLeaveType(typeSelect.value)) {
            if (endDateInput) {
                endDateInput.required = false;
                endDateInput.disabled = false;
            }
            if (overtimeDateHint) overtimeDateHint.classList.add('hidden');
            if (endDateHint) endDateHint.classList.remove('hidden');
            if (endDateRequiredSpan) {
                endDateRequiredSpan.classList.add('text-gray-400');
                endDateRequiredSpan.classList.remove('text-red-500');
                endDateRequiredSpan.textContent = '(Optional)';
            }
            startDateInput.removeAttribute('min');
            startDateInput.removeAttribute('max');
            if (endDateInput) {
                endDateInput.removeAttribute('min');
                endDateInput.removeAttribute('max');
            }
        } else if (allowsPastLeaveDates(typeSelect.value)) {
            startDateInput.removeAttribute('min');
            startDateInput.removeAttribute('max');
            if (endDateInput) {
                endDateInput.removeAttribute('min');
                endDateInput.removeAttribute('max');
                endDateInput.required = false;
            }
            if (overtimeDateHint) overtimeDateHint.classList.add('hidden');
            if (endDateHint) endDateHint.classList.remove('hidden');
            if (endDateRequiredSpan) {
                endDateRequiredSpan.classList.add('text-gray-400');
                endDateRequiredSpan.classList.remove('text-red-500');
                endDateRequiredSpan.textContent = '(Optional)';
            }
        } else if (requiresAdvanceNotice(typeSelect.value)) {
            // Employees and students: tomorrow or later (at least 24 hours before the effective date).
            startDateInput.setAttribute('min', tomorrow);
            startDateInput.removeAttribute('max');
            if (startDateInput.value && startDateInput.value < tomorrow) {
                startDateInput.value = tomorrow;
            }
            if (endDateInput) {
                endDateInput.removeAttribute('max');
                endDateInput.required = false;
                if (endDateInput.value && endDateInput.value < (startDateInput.value || tomorrow)) {
                    endDateInput.value = startDateInput.value || tomorrow;
                }
            }
            if (overtimeDateHint) overtimeDateHint.classList.add('hidden');
            if (endDateHint) endDateHint.classList.remove('hidden');
            if (endDateRequiredSpan) {
                endDateRequiredSpan.classList.add('text-gray-400');
                endDateRequiredSpan.classList.remove('text-red-500');
                endDateRequiredSpan.textContent = '(Optional)';
            }
        } else if (canBypassAdvanceNotice) {
            startDateInput.removeAttribute('min');
            startDateInput.removeAttribute('max');
            if (endDateInput) {
                endDateInput.removeAttribute('max');
                endDateInput.required = false;
            }
            if (overtimeDateHint) overtimeDateHint.classList.add('hidden');
            if (endDateHint) endDateHint.classList.remove('hidden');
            if (endDateRequiredSpan) {
                endDateRequiredSpan.classList.add('text-gray-400');
                endDateRequiredSpan.classList.remove('text-red-500');
                endDateRequiredSpan.textContent = '(Optional)';
            }
        } else {
            startDateInput.setAttribute('min', today);
            startDateInput.removeAttribute('max');
            if (endDateInput) {
                endDateInput.removeAttribute('max');
                endDateInput.required = false;
            }
            if (overtimeDateHint) overtimeDateHint.classList.add('hidden');
            if (endDateHint) endDateHint.classList.remove('hidden');
            if (endDateRequiredSpan) {
                endDateRequiredSpan.classList.add('text-gray-400');
                endDateRequiredSpan.classList.remove('text-red-500');
                endDateRequiredSpan.textContent = '(Optional)';
            }
        }

        if (isStructuredHoursType(typeSelect.value)) {
            overtimeSection.classList.remove('hidden');
            if (overtimeSpecificDatesContainer && !isOvertimeTravelTimeSelected()) {
                overtimeSpecificDatesContainer.classList.remove('hidden');
            } else if (overtimeSpecificDatesContainer) {
                overtimeSpecificDatesContainer.classList.add('hidden');
            }
        } else {
            overtimeSection.classList.add('hidden');
            if (overtimeSpecificDatesContainer) overtimeSpecificDatesContainer.classList.add('hidden');
        }

        if (overtimeWorkTypeField) {
            if (typeSelect.value === 'overtime') {
                overtimeWorkTypeField.classList.remove('hidden');
            } else {
                overtimeWorkTypeField.classList.add('hidden');
            }
        }

        updateOvertimeTravelLocationField();

        if (typeSelect.value === 'work_from_home') {
            wfhSection.classList.remove('hidden');
        } else {
            wfhSection.classList.add('hidden');
        }

        if (typeSelect.value === 'offset') {
            offsetSection.classList.remove('hidden');
        } else {
            offsetSection.classList.add('hidden');
        }

        if (typeSelect.value === 'leave_credits_convert_to_cash') {
            if (convertToCashSection) convertToCashSection.classList.remove('hidden');
            if (dateRangeSection) dateRangeSection.classList.add('hidden');
            if (startDateInput) {
                startDateInput.required = false;
                startDateInput.value = leaveDateBounds.today;
            }
            if (endDateInput) {
                endDateInput.required = false;
                endDateInput.value = leaveDateBounds.today;
            }
            if (convertDaysInput) convertDaysInput.required = true;
        } else {
            if (convertToCashSection) convertToCashSection.classList.add('hidden');
            if (dateRangeSection) dateRangeSection.classList.remove('hidden');
            if (startDateInput) startDateInput.required = true;
            if (convertDaysInput) convertDaysInput.required = false;
        }

        if (travelSection) {
            if (typeSelect.value === 'travel') {
                travelSection.classList.remove('hidden');
            } else {
                travelSection.classList.add('hidden');
            }
        }

        if (travelAdditionalTimeNotice) {
            if (typeSelect.value === 'travel') {
                travelAdditionalTimeNotice.classList.remove('hidden');
            } else {
                travelAdditionalTimeNotice.classList.add('hidden');
            }
        }

        updateNoBalancePrompt();

        // For Travel: "Location of travel" required; hide Supporting Document
        const reasonLabelText = document.getElementById('reason-label-text');
        const reasonInput = document.getElementById('reason');
        const reasonHelp = document.getElementById('reason-help');
        const reasonTravelHelp = document.getElementById('reason-travel-help');
        if (typeSelect.value === 'travel') {
            if (reasonLabelText) reasonLabelText.textContent = 'Location of travel ';
            if (reasonHelp) reasonHelp.classList.add('hidden');
            if (reasonTravelHelp) reasonTravelHelp.classList.remove('hidden');
            if (reasonInput) reasonInput.placeholder = 'Enter location or destination of travel...';
            if (supportingSection) supportingSection.classList.add('hidden');
        } else {
            if (reasonLabelText) reasonLabelText.textContent = 'Reason ';
            if (reasonHelp) reasonHelp.classList.remove('hidden');
            if (reasonTravelHelp) reasonTravelHelp.classList.add('hidden');
            if (reasonInput) reasonInput.placeholder = 'Please provide a reason for this request...';
            if (supportingSection) supportingSection.classList.remove('hidden');
            if (isOvertimeTravelTimeSelected()) {
                if (supportingSection) supportingSection.classList.add('hidden');
            } else if (isStructuredHoursType(typeSelect.value)) {
                if (supportingRequiredSpan) { supportingRequiredSpan.classList.remove('text-gray-400'); supportingRequiredSpan.classList.add('text-red-500'); supportingRequiredSpan.textContent = '*'; }
                const supportingLabel = document.getElementById('supporting-label-text');
                if (supportingLabel) {
                    supportingLabel.textContent = isStudent
                        ? 'Hubstaff Screenshot(s)'
                        : 'Supporting Document (e.g., Hubstaff screenshots)';
                }
                if (supportingHelp) {
                    supportingHelp.textContent = isStudent
                        ? 'Required for Additional Time. Upload Hubstaff screenshot(s) proving the hours (JPG/PNG/PDF), up to 5 files, 5MB max each.'
                        : 'Required for Overtime. Upload up to 5 files (PDF/JPG/PNG), 5MB max per file.';
                }
            } else if (isParentalLeaveType(typeSelect.value)) {
                const parentalRule = parentalLeaveRules[typeSelect.value];
                if (supportingRequiredSpan) { supportingRequiredSpan.classList.remove('text-gray-400'); supportingRequiredSpan.classList.add('text-red-500'); supportingRequiredSpan.textContent = '*'; }
                const supportingLabel = document.getElementById('supporting-label-text');
                if (supportingLabel) supportingLabel.textContent = 'Supporting Document (required proof)';
                if (supportingHelp) supportingHelp.textContent = `${parentalRule.help} Upload up to 5 files (PDF/JPG/PNG), 5MB max per file.`;
            } else {
                if (supportingRequiredSpan) { supportingRequiredSpan.classList.remove('text-red-500'); supportingRequiredSpan.classList.add('text-gray-400'); supportingRequiredSpan.textContent = '(Optional)'; }
                const supportingLabel = document.getElementById('supporting-label-text');
                if (supportingLabel) supportingLabel.textContent = 'Supporting Document (e.g., Hubstaff screenshots)';
                if (supportingHelp) supportingHelp.textContent = 'Optional, upload up to 5 files (PDF/JPG/PNG), 5MB max per file.';
            }
        }

        updateOvertimeTravelTimeRequirements();
        syncConditionalRequiredFields();
        updateParentalLeaveNotice();

        if (!isOvertimeTravelTimeSelected()) {
            resetTravelTimeTermsAgreed();
            closeTravelTimeAgreementModal();
        }

        syncEndDateMin();
        applyAutoParentalEndDate();
        renderOvertimeSpecificDates();

        @if(isset($balances['work_from_home']))
        if (typeSelect.value === 'work_from_home') {
            refreshWfhBalance();
        }
        @endif
    }

    typeSelect.addEventListener('change', updateRequestTypeSections);
    @if(isset($balances['work_from_home']))
    if (startDateInput) {
        startDateInput.addEventListener('change', refreshWfhBalance);
    }
    if (endDateInput) {
        endDateInput.addEventListener('change', refreshWfhBalance);
    }
    @endif
    if (offsetHoursInput) {
        offsetHoursInput.addEventListener('input', updateNoBalancePrompt);
    }
    if (convertDaysInput) {
        convertDaysInput.addEventListener('input', updateNoBalancePrompt);
    }
    // Initialize on page load (for validation errors / old input)
    const oldType = '{{ old("type") }}';
    if (canBypassAdvanceNotice) {
        startDateInput.removeAttribute('min');
    } else if (allowsPastLeaveDates(oldType) || isParentalLeaveType(oldType) || oldType === 'travel') {
        startDateInput.removeAttribute('min');
    } else if (!isStructuredHoursType(oldType) && !requiresAdvanceNotice(oldType)) {
        startDateInput.setAttribute('min', today);
    } else if (requiresAdvanceNotice(oldType)) {
        startDateInput.setAttribute('min', tomorrow);
    }
    function getSelectedOvertimeWorkType() {
        const checked = document.querySelector('input[name="overtime_work_type"]:checked');
        return checked ? checked.value : '';
    }

    function isOvertimeTravelTimeSelected() {
        return typeSelect.value === 'overtime' && getSelectedOvertimeWorkType() === 'travel_time';
    }

    function syncConditionalRequiredFields() {
        const type = typeSelect.value;
        const structured = isStructuredHoursType(type);
        const travelOvertime = isOvertimeTravelTimeSelected();
        const reasonInput = document.getElementById('reason');
        const wfhMode = document.getElementById('wfh_mode');
        const wfhAddress = document.getElementById('wfh_address');
        const wfhTasks = document.getElementById('wfh_tasks');

        if (overtimeTasksInput) {
            overtimeTasksInput.required = structured && !travelOvertime;
        }

        if (travelTimeLocationSelect) {
            const showTravelLocation = type === 'overtime' && getSelectedOvertimeWorkType() === 'travel_time';
            travelTimeLocationSelect.required = !!(showTravelLocation && travelTimeLocationSelect.options.length > 1);
        }

        if (supportingInput) {
            supportingInput.required = (structured && !travelOvertime && type !== 'travel') || isParentalLeaveType(type);
        }

        syncReasonRequiredUi(type);

        if (wfhMode) wfhMode.required = type === 'work_from_home';
        if (wfhAddress) wfhAddress.required = type === 'work_from_home';
        if (wfhTasks) wfhTasks.required = type === 'work_from_home';
        if (convertDaysInput) convertDaysInput.required = type === 'leave_credits_convert_to_cash';
    }

    function updateOvertimeTravelTimeRequirements() {
        const travelOvertime = isOvertimeTravelTimeSelected();

        if (overtimeTasksField) {
            overtimeTasksField.classList.toggle('hidden', travelOvertime);
        }
        if (overtimeTasksInput && travelOvertime) {
            overtimeTasksInput.value = '';
        }

        if (overtimeSpecificDatesContainer) {
            if (isStructuredHoursType(typeSelect.value) && !travelOvertime) {
                overtimeSpecificDatesContainer.classList.remove('hidden');
            } else {
                overtimeSpecificDatesContainer.classList.add('hidden');
            }
        }

        updateOvertimeDateRangeRules();

        if (supportingSection && typeSelect.value !== 'travel') {
            supportingSection.classList.toggle('hidden', travelOvertime);
        }
        if (supportingRequiredSpan && ((!travelOvertime && isStructuredHoursType(typeSelect.value) && typeSelect.value !== 'travel') || isParentalLeaveType(typeSelect.value))) {
            supportingRequiredSpan.classList.remove('text-gray-400');
            supportingRequiredSpan.classList.add('text-red-500');
            supportingRequiredSpan.textContent = '*';
        } else if (supportingRequiredSpan && typeSelect.value !== 'travel') {
            supportingRequiredSpan.classList.remove('text-red-500');
            supportingRequiredSpan.classList.add('text-gray-400');
            supportingRequiredSpan.textContent = '(Optional)';
        }

        syncConditionalRequiredFields();
    }

    function updateOvertimeTravelLocationField() {
        if (!overtimeTravelLocationField) {
            return;
        }

        const show = typeSelect.value === 'overtime' && getSelectedOvertimeWorkType() === 'travel_time';
        overtimeTravelLocationField.classList.toggle('hidden', !show);

        updateTravelDeductionPreview();
        updateOvertimeTravelTimeRequirements();
    }

    function parseHmToMinutes(text) {
        const value = (text || '').trim();
        const match = value.match(/^(\d{1,3}):(\d{2})$/);
        if (!match) {
            return null;
        }
        const minutes = parseInt(match[2], 10);
        if (minutes < 0 || minutes > 59) {
            return null;
        }
        return (parseInt(match[1], 10) * 60) + minutes;
    }

    function formatMinutesToHm(totalMinutes) {
        if (totalMinutes <= 0) {
            return '00:00';
        }
        const h = Math.floor(totalMinutes / 60);
        const m = totalMinutes % 60;
        return String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0');
    }

    function getSelectedTravelMinutes() {
        if (!travelTimeLocationSelect) {
            return null;
        }
        const option = travelTimeLocationSelect.options[travelTimeLocationSelect.selectedIndex];
        if (!option || !option.value) {
            return null;
        }
        return parseHmToMinutes(option.dataset.hours || '');
    }

    function getSelectedTravelLocationName() {
        if (!travelTimeLocationSelect) {
            return '—';
        }
        const option = travelTimeLocationSelect.options[travelTimeLocationSelect.selectedIndex];
        if (!option || !option.value) {
            return '—';
        }
        return option.dataset.name || option.textContent.split('—')[0].trim() || '—';
    }

    function resetTravelTimeTermsAgreed() {
        const termsAgreed = document.getElementById('travel_time_terms_agreed');
        if (termsAgreed) {
            termsAgreed.value = '0';
        }
    }

    function populateTravelTimeAgreementModal() {
        const grossMinutes = parseHmToMinutes(overtimeHoursGrossInput?.value || overtimeHoursInput?.value || '');
        const travelMinutes = getSelectedTravelMinutes();
        const netMinutes = grossMinutes !== null && travelMinutes !== null ? grossMinutes - travelMinutes : null;
        const grossHm = grossMinutes !== null ? formatMinutesToHm(grossMinutes) : '—';
        const travelHm = travelMinutes !== null ? formatMinutesToHm(travelMinutes) : '—';
        const netHm = netMinutes !== null && netMinutes > 0 ? formatMinutesToHm(netMinutes) : '—';

        const locationEl = document.getElementById('travel-agreement-location');
        const travelEl = document.getElementById('travel-agreement-travel-hours');
        const grossEl = document.getElementById('travel-agreement-gross-hours');
        const netEl = document.getElementById('travel-agreement-net-hours');

        if (locationEl) locationEl.textContent = getSelectedTravelLocationName();
        if (travelEl) travelEl.textContent = travelHm + ' hrs';
        if (grossEl) grossEl.textContent = grossHm + ' hrs';
        if (netEl) netEl.textContent = netHm + ' hrs';
    }

    function setTravelTimeAgreementSubmitting(isSubmitting) {
        const modal = document.getElementById('travel-time-agreement-modal');
        const checkbox = document.getElementById('travel-time-agreement-checkbox');
        const confirmBtn = document.getElementById('travel-time-agreement-confirm-btn');
        const spinner = document.getElementById('travel-agreement-confirm-spinner');
        const confirmText = document.getElementById('travel-agreement-confirm-text');

        if (!confirmBtn || !confirmText) {
            return;
        }

        modal?.querySelectorAll('[data-travel-agreement-dismiss]').forEach(function (el) {
            if (el.tagName === 'BUTTON') {
                el.disabled = isSubmitting;
            } else {
                el.classList.toggle('pointer-events-none', isSubmitting);
            }
        });

        if (checkbox) {
            checkbox.disabled = isSubmitting;
        }

        confirmBtn.disabled = isSubmitting || !checkbox?.checked;
        confirmBtn.setAttribute('aria-busy', isSubmitting ? 'true' : 'false');

        if (spinner) {
            spinner.classList.toggle('hidden', !isSubmitting);
        }

        confirmText.textContent = isSubmitting ? 'Processing...' : 'Agree and Submit';
    }

    function resetTravelTimeAgreementIfBlocked() {
        const confirmBtn = document.getElementById('travel-time-agreement-confirm-btn');
        if (confirmBtn?.getAttribute('aria-busy') === 'true') {
            setTravelTimeAgreementSubmitting(false);
        }
    }

    function openTravelTimeAgreementModal() {
        if (!isOvertimeTravelTimeSelected()) {
            return;
        }

        const modal = document.getElementById('travel-time-agreement-modal');
        const checkbox = document.getElementById('travel-time-agreement-checkbox');
        const confirmBtn = document.getElementById('travel-time-agreement-confirm-btn');
        if (!modal) {
            return;
        }
        populateTravelTimeAgreementModal();
        setTravelTimeAgreementSubmitting(false);
        if (checkbox) checkbox.checked = false;
        if (confirmBtn) confirmBtn.disabled = true;
        modal.classList.remove('hidden');
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('overflow-hidden');
    }

    function closeTravelTimeAgreementModal() {
        const confirmBtn = document.getElementById('travel-time-agreement-confirm-btn');
        if (confirmBtn?.getAttribute('aria-busy') === 'true') {
            return;
        }

        const modal = document.getElementById('travel-time-agreement-modal');
        if (!modal) {
            return;
        }
        modal.classList.add('hidden');
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('overflow-hidden');
    }

    function initTravelTimeAgreementModal() {
        const modal = document.getElementById('travel-time-agreement-modal');
        const checkbox = document.getElementById('travel-time-agreement-checkbox');
        const confirmBtn = document.getElementById('travel-time-agreement-confirm-btn');
        if (!modal) {
            return;
        }

        modal.querySelectorAll('[data-travel-agreement-dismiss]').forEach(function (el) {
            el.addEventListener('click', closeTravelTimeAgreementModal);
        });

        if (checkbox && confirmBtn) {
            checkbox.addEventListener('change', function () {
                confirmBtn.disabled = !checkbox.checked;
            });
        }

        if (confirmBtn) {
            confirmBtn.addEventListener('click', function () {
                const termsAgreed = document.getElementById('travel_time_terms_agreed');
                if (!checkbox?.checked || !termsAgreed) {
                    return;
                }
                termsAgreed.value = '1';
                setTravelTimeAgreementSubmitting(true);
                const form = document.getElementById('leave-request-form');
                if (form && submitBtn) {
                    form.requestSubmit(submitBtn);
                } else if (submitBtn) {
                    submitBtn.click();
                }
            });
        }

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !modal.classList.contains('hidden')
                && confirmBtn?.getAttribute('aria-busy') !== 'true') {
                closeTravelTimeAgreementModal();
            }
        });
    }

    function syncOvertimeGrossFromInput() {
        if (!overtimeHoursInput) {
            return;
        }
        const minutes = parseHmToMinutes(overtimeHoursInput.value);
        if (minutes !== null && overtimeHoursGrossInput) {
            overtimeHoursGrossInput.value = overtimeHoursInput.value.trim();
        }
        updateTravelDeductionPreview();
    }

    function updateTravelDeductionPreview() {
        if (!overtimeTravelDeductionNote) {
            return;
        }

        if (typeSelect.value !== 'overtime' || getSelectedOvertimeWorkType() !== 'travel_time') {
            overtimeTravelDeductionNote.classList.add('hidden');
            overtimeTravelDeductionNote.textContent = '';
            return;
        }

        const grossMinutes = parseHmToMinutes(overtimeHoursGrossInput?.value || overtimeHoursInput?.value || '');
        const travelMinutes = getSelectedTravelMinutes();

        if (grossMinutes === null || travelMinutes === null) {
            overtimeTravelDeductionNote.classList.add('hidden');
            overtimeTravelDeductionNote.textContent = '';
            return;
        }

        const netMinutes = grossMinutes - travelMinutes;
        const travelHm = formatMinutesToHm(travelMinutes);
        const netHm = formatMinutesToHm(Math.max(0, netMinutes));

        overtimeTravelDeductionNote.classList.remove('hidden');
        if (netMinutes <= 0) {
            overtimeTravelDeductionNote.textContent = 'Travel time (' + travelHm + ' hrs) exceeds or equals your total hours. Enter a higher total.';
            overtimeTravelDeductionNote.classList.add('text-red-600');
            overtimeTravelDeductionNote.classList.remove('text-indigo-700');
        } else {
            overtimeTravelDeductionNote.textContent = 'Travel time (' + travelHm + ' hrs) will be deducted. Net overtime: ' + netHm + ' hrs.';
            overtimeTravelDeductionNote.classList.add('text-indigo-700');
            overtimeTravelDeductionNote.classList.remove('text-red-600');
        }
    }

    function applySelectedTravelLocationHours() {
        syncOvertimeGrossFromInput();
    }

    if (overtimeHoursInput) {
        overtimeHoursInput.addEventListener('input', function () {
            resetTravelTimeTermsAgreed();
            syncOvertimeGrossFromInput();
        });
    }

    document.querySelectorAll('.overtime-work-type-radio').forEach(function (radio) {
        radio.addEventListener('change', function () {
            resetTravelTimeTermsAgreed();
            updateOvertimeTravelLocationField();
            if (radio.value === 'travel_time' && radio.checked) {
                applySelectedTravelLocationHours();
            } else if (radio.value === 'office_work' && radio.checked) {
                updateOvertimeTravelTimeRequirements();
            }
        });
    });

    if (travelTimeLocationSelect) {
        travelTimeLocationSelect.addEventListener('change', function () {
            resetTravelTimeTermsAgreed();
            applySelectedTravelLocationHours();
        });
    }

    initTravelTimeAgreementModal();

    updateRequestTypeSections();
    updateOvertimeTravelLocationField();
    syncOvertimeGrossFromInput();

    @if($errors->has('travel_time_terms_agreed') && old('type') === 'overtime' && old('overtime_work_type') === 'travel_time' && auth()->user()->role !== 'student')
    openTravelTimeAgreementModal();
    @endif

    if (window.showNoBalanceModalOnLoad && noBalanceModal) {
        noBalanceModal.classList.remove('hidden');
    }

    // Simple time input formatter (HH:MM), max 4 digits, no AM/PM
    document.querySelectorAll('.time-input').forEach(function (input) {
        input.addEventListener('input', function () {
            let digits = this.value.replace(/\D/g, '').slice(0, 4);
            if (digits.length <= 2) {
                this.value = digits;
            } else {
                const h = digits.slice(0, 2);
                const m = digits.slice(2);
                this.value = m ? h + ':' + m : h;
            }
        });
    });

    // Form submission with loading animation
    const form = document.getElementById('leave-request-form');
    const submitIcon = document.getElementById('submit-icon');
    const submitText = document.getElementById('submit-text');

    form.addEventListener('submit', function(e) {
        const type = typeSelect.value;
        if (type && hasNoBalanceForType(type)) {
            e.preventDefault();
            resetTravelTimeAgreementIfBlocked();
            updateNoBalancePrompt();
            return;
        }

        if (isStructuredHoursType(type)) {
            clampOvertimeDateInputs();
            syncOvertimeGrossFromInput();
            if (type === 'overtime' && getSelectedOvertimeWorkType() === 'travel_time') {
                const grossMinutes = parseHmToMinutes(overtimeHoursGrossInput?.value || overtimeHoursInput?.value || '');
                const travelMinutes = getSelectedTravelMinutes();
                if (grossMinutes === null || travelMinutes === null) {
                    e.preventDefault();
                    resetTravelTimeAgreementIfBlocked();
                    alert('Please enter total overtime hours and select a travel location.');
                    return;
                }
                if (grossMinutes - travelMinutes <= 0) {
                    e.preventDefault();
                    resetTravelTimeAgreementIfBlocked();
                    alert('Total overtime hours must be greater than the selected travel time.');
                    return;
                }
                const termsAgreed = document.getElementById('travel_time_terms_agreed');
                if (termsAgreed?.value !== '1') {
                    e.preventDefault();
                    openTravelTimeAgreementModal();
                    return;
                }
            }
            const maxD = getOvertimeMaxDate();
            const minD = getOvertimeMinDate();
            if (!startDateInput.value || !endDateInput?.value
                || startDateInput.value > maxD || endDateInput.value > maxD
                || startDateInput.value < minD || endDateInput.value < minD) {
                e.preventDefault();
                resetTravelTimeAgreementIfBlocked();
                alert(maxD > leaveDateBounds.today
                    ? `Dates must be between the last ${getOvertimeLookbackDays()} days and ${maxD}.`
                    : `Dates must be within the last ${getOvertimeLookbackDays()} days through today.`);
                return;
            }
        }

        // Disable submit button and show loading state
        submitBtn.disabled = true;
        submitIcon.outerHTML = '<svg id="submit-icon" class="animate-spin h-5 w-5 mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>';
        submitText.textContent = 'Submitting...';

        // Allow form to submit normally
        // The form will continue with its default submission behavior
    });
</script>
@endsection

