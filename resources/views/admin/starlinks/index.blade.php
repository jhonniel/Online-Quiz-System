@extends('layouts.admin')

@section('title', 'Starlinks')
@section('page-title', 'Starlinks')

@section('content')
<div class="px-3 sm:px-4 lg:px-6 py-4 w-full min-w-0" x-data="starlinkViewModal">
    {{-- Page header --}}
    <div class="mb-6 sm:mb-8">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <h1 class="text-xl sm:text-2xl font-bold text-gray-900 tracking-tight">Starlink Devices</h1>
                <p class="mt-1 text-sm text-gray-500">Manage Starlink devices, account links, and device details.</p>
            </div>
            <div class="grid grid-cols-2 gap-2 w-full sm:flex sm:flex-wrap sm:w-auto sm:gap-2">
                <a href="{{ url('/admin/linked-accounts') }}" class="inline-flex items-center justify-center px-3 py-2.5 sm:px-4 border border-gray-200 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors min-h-[44px] touch-manipulation">
                    <svg class="w-4 h-4 mr-2 text-gray-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"></path></svg>
                    <span class="truncate">Subscriptions</span>
                </a>
                <a href="{{ url('/admin/omadas') }}" class="inline-flex items-center justify-center px-3 py-2.5 sm:px-4 border border-gray-200 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors min-h-[44px] touch-manipulation">
                    <svg class="w-4 h-4 mr-2 text-gray-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2m14-8V6a2 2 0 00-2-2m-4 0a2 2 0 00-2 2v4a2 2 0 002 2m4 0h2"></path></svg>
                    Omada
                </a>
                <a href="{{ url('/admin/starlinks/create') }}" class="col-span-2 sm:col-span-1 inline-flex items-center justify-center px-3 py-2.5 sm:px-4 border border-transparent rounded-lg text-sm font-medium text-white bg-indigo-600 hover:bg-indigo-700 transition-colors shadow-sm min-h-[44px] touch-manipulation">
                    <svg class="w-4 h-4 mr-2 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                    Add Starlink
                </a>
                <a href="{{ url('/admin/starlinks/import') }}" class="inline-flex items-center justify-center px-3 py-2.5 sm:px-4 border border-gray-200 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors min-h-[44px] touch-manipulation">
                    <svg class="w-4 h-4 mr-2 text-gray-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
                    Import CSV
                </a>
                <a href="{{ url('/admin/starlinks/import/template') }}" class="inline-flex items-center justify-center px-3 py-2.5 sm:px-4 border border-gray-200 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors min-h-[44px] touch-manipulation" download>
                    <svg class="w-4 h-4 mr-2 text-gray-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    <span class="truncate">Sample template</span>
                </a>
                <a href="{{ url('/admin/starlinks/export/csv') . '?' . http_build_query(request()->only(['search', 'status_filter', 'account_email_filter', 'client_name_filter'])) }}" class="inline-flex items-center justify-center px-3 py-2.5 sm:px-4 border border-emerald-200 rounded-lg text-sm font-medium text-emerald-700 bg-emerald-50 hover:bg-emerald-100 transition-colors min-h-[44px] touch-manipulation">
                    <svg class="w-4 h-4 mr-2 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v8m0 0l-3-3m3 3l3-3M4 16v1a2 2 0 002 2h12a2 2 0 002-2v-1"></path></svg>
                    Export CSV
                </a>
                <a href="{{ url('/admin/starlinks/export/pdf') . '?' . http_build_query(request()->only(['search', 'status_filter', 'account_email_filter', 'client_name_filter'])) }}" class="inline-flex items-center justify-center px-3 py-2.5 sm:px-4 border border-red-200 rounded-lg text-sm font-medium text-red-700 bg-red-50 hover:bg-red-100 transition-colors min-h-[44px] touch-manipulation">
                    <svg class="w-4 h-4 mr-2 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h6m-8 8h14a2 2 0 002-2V8l-6-6H5a2 2 0 00-2 2v14a2 2 0 002 2z"></path></svg>
                    Export PDF
                </a>
            </div>
        </div>
    </div>

    <div class="mb-5 rounded-lg border border-indigo-100 bg-indigo-50 px-4 py-3 text-sm text-indigo-900">
        Incoming and overdue billing reminders (with a PDF per device) are sent to emails configured in
        <a href="{{ url('/admin/settings') }}" class="font-semibold underline hover:text-indigo-700">Admin → Settings → General</a>
        under <span class="font-medium">Subscription Reminder Emails</span>
        → <span class="font-medium">Admin Notification Emails (Starlink Billing)</span>.
        Rows highlighted in <span class="font-semibold text-red-700">red</span> have an advance payment ending within 1 month.
        Rows highlighted in <span class="font-semibold text-amber-700">yellow</span> have an advance payment that is already over.
    </div>

    @if(session('success'))
        <div class="mb-6 rounded-lg bg-green-50 border border-green-200 p-4 text-sm text-green-800 flex items-start sm:items-center">
            <svg class="w-5 h-5 mr-2 text-green-500 flex-shrink-0 mt-0.5 sm:mt-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
            <span class="min-w-0 break-words">{{ session('success') }}</span>
        </div>
    @endif

    {{-- Table card --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-4 sm:px-6 py-4 border-b border-gray-200 bg-gray-50/50">
            <div class="flex flex-col gap-4">
                <div>
                    <h2 class="text-base font-semibold text-gray-900">All devices</h2>
                    <p class="text-sm text-gray-500 mt-0.5">{{ $starlinks->total() }} device{{ $starlinks->total() !== 1 ? 's' : '' }}{!! (!empty($search) || !empty($statusFilter) || !empty($accountEmailFilter) || !empty($clientNameFilter)) ? ' <span class="text-gray-600">(filtered results)</span>' : '' !!}</p>
                </div>
                <form method="GET" action="{{ url('/admin/starlinks') }}" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_150px_minmax(0,1fr)_minmax(0,1fr)_auto_auto] gap-2 w-full">
                    <div class="relative sm:col-span-2 xl:col-span-1">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none text-gray-400">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                        </span>
                        <input type="text" name="search" value="{{ old('search', $search ?? '') }}" placeholder="Search account, ID, serial, location, plan…" class="block w-full h-11 sm:h-10 pl-10 pr-3 rounded-lg border border-gray-300 text-base sm:text-sm placeholder-gray-400 focus:ring-indigo-500 focus:border-indigo-500" />
                    </div>
                    <select name="status_filter" class="block w-full h-11 sm:h-10 px-3 rounded-lg border border-gray-300 text-base sm:text-sm text-gray-700 focus:ring-indigo-500 focus:border-indigo-500">
                        <option value="">All Statuses</option>
                        <option value="Active" {{ (($statusFilter ?? '') === 'Active') ? 'selected' : '' }}>Active</option>
                        <option value="Inactive" {{ (($statusFilter ?? '') === 'Inactive') ? 'selected' : '' }}>Inactive</option>
                    </select>
                    <select name="account_email_filter" class="block w-full h-11 sm:h-10 px-3 rounded-lg border border-gray-300 text-base sm:text-sm text-gray-700 focus:ring-indigo-500 focus:border-indigo-500">
                        <option value="">All Account / Email</option>
                        @foreach(($accountEmailOptions ?? []) as $emailOption)
                            <option value="{{ $emailOption }}" {{ (($accountEmailFilter ?? '') === $emailOption) ? 'selected' : '' }}>{{ $emailOption }}</option>
                        @endforeach
                    </select>
                    <select name="client_name_filter" class="block w-full h-11 sm:h-10 px-3 rounded-lg border border-gray-300 text-base sm:text-sm text-gray-700 focus:ring-indigo-500 focus:border-indigo-500">
                        <option value="">All Client Names</option>
                        @foreach(($clientNameOptions ?? []) as $clientNameOption)
                            <option value="{{ $clientNameOption }}" {{ (($clientNameFilter ?? '') === $clientNameOption) ? 'selected' : '' }}>{{ $clientNameOption }}</option>
                        @endforeach
                    </select>
                    <div class="grid grid-cols-2 gap-2 sm:contents">
                        <button type="submit" class="h-11 sm:h-10 px-4 rounded-lg text-sm font-medium text-white bg-indigo-600 hover:bg-indigo-700 transition-colors whitespace-nowrap touch-manipulation">Search</button>
                        @if(!empty($search) || !empty($statusFilter) || !empty($accountEmailFilter) || !empty($clientNameFilter))
                            <a href="{{ url('/admin/starlinks') }}" class="inline-flex items-center justify-center h-11 sm:h-10 px-4 rounded-lg text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 transition-colors whitespace-nowrap touch-manipulation">Clear</a>
                        @endif
                    </div>
                </form>
            </div>
        </div>

        {{-- Mobile: card list --}}
        <div class="md:hidden divide-y divide-gray-200">
            @forelse($starlinks as $starlink)
                @php
                    $overdueCount = $overdueCounts[$starlink->id] ?? 0;
                    $statusLower = strtolower($starlink->status ?? '');
                    $statusClass = $statusLower === 'active' ? 'bg-emerald-100 text-emerald-800' : ($statusLower === 'inactive' ? 'bg-gray-100 text-gray-700' : 'bg-amber-100 text-amber-800');
                    $groupLeaderId = $starlink->replacement_group_id ?? null;
                    $isGrouped = $groupLeaderId && (($replacementGroupSummaries[$groupLeaderId]['count'] ?? 0) > 1);
                    $advanceExpiringSoon = $starlink->isAdvancePaymentExpiringSoon();
                    $advanceOver = $starlink->isAdvancePaymentOver();
                    $rowHighlight = $advanceOver
                        ? 'border-l-4 border-amber-400 bg-amber-50'
                        : ($advanceExpiringSoon
                            ? 'border-l-4 border-red-500 bg-red-50/70'
                            : ($isGrouped ? 'border-l-4 border-sky-300 bg-sky-50/30' : ''));
                @endphp
                <div class="p-4 space-y-3 {{ $rowHighlight }}">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium text-gray-900 break-words">{{ $starlink->account_linked_email ?: ($starlink->linkedAccount->email ?? '—') }}</p>
                            @if($starlink->linkedAccount && $starlink->linkedAccount->name)
                                <p class="text-xs text-gray-500 mt-0.5 break-words">{{ $starlink->linkedAccount->name }}</p>
                            @endif
                            @include('admin.starlinks.partials.replacement-group-links', ['starlink' => $starlink, 'replacementGroupSummaries' => $replacementGroupSummaries ?? []])
                            @if($advanceOver)
                                <p class="mt-1 text-xs font-semibold text-amber-800">Advance payment over</p>
                            @elseif($advanceExpiringSoon)
                                <p class="mt-1 text-xs font-semibold text-red-700">Advance payment ending soon · next billing approaching</p>
                            @endif
                        </div>
                        @if($starlink->status)
                            <span class="inline-flex flex-shrink-0 items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $statusClass }}">{{ $starlink->status }}</span>
                        @endif
                    </div>
                    <dl class="grid grid-cols-2 gap-x-3 gap-y-2 text-xs">
                        <div>
                            <dt class="font-medium text-gray-500">Starlink ID</dt>
                            <dd class="mt-0.5 text-gray-900 font-mono break-all">{{ $starlink->starlink_id ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt class="font-medium text-gray-500">Kit No.</dt>
                            <dd class="mt-0.5 text-gray-900 font-mono break-all">{{ $starlink->kit_number ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt class="font-medium text-gray-500">Office / Location</dt>
                            <dd class="mt-0.5 text-gray-900 break-words">{{ $starlink->office_location ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt class="font-medium text-gray-500">Client Name</dt>
                            <dd class="mt-0.5 text-gray-900 break-words">{{ $starlink->municipality ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt class="font-medium text-gray-500">Start Date</dt>
                            <dd class="mt-0.5 text-gray-900">{{ $starlink->start_date ? \Illuminate\Support\Carbon::parse($starlink->start_date)->format('M d, Y') : '—' }}</dd>
                        </div>
                        <div>
                            <dt class="font-medium text-gray-500">Advance payment until</dt>
                            <dd class="mt-0.5 {{ $advanceOver ? 'text-amber-800 font-semibold' : ($advanceExpiringSoon ? 'text-red-700 font-semibold' : 'text-gray-900') }}">
                                {{ $starlink->advance_payment_until ? $starlink->advance_payment_until->format('M d, Y') : '—' }}
                                @if($advanceOver)
                                    <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded text-[11px] font-medium bg-amber-200 text-amber-900">Over</span>
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="font-medium text-gray-500">Plan</dt>
                            <dd class="mt-0.5 text-gray-900 break-words">{{ $starlink->plan ?: '—' }}</dd>
                        </div>
                        <div class="col-span-2">
                            <dt class="font-medium text-gray-500">Overdue cycles</dt>
                            <dd class="mt-0.5">
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium {{ $overdueCount > 0 ? 'bg-amber-100 text-amber-800' : 'bg-gray-100 text-gray-500' }}">{{ $overdueCount }}</span>
                            </dd>
                        </div>
                    </dl>
                    <div class="flex flex-wrap gap-2 pt-1">
                        <button type="button" @click.prevent="openView({{ $starlink->id }})" class="inline-flex flex-1 sm:flex-none items-center justify-center px-3 py-2 rounded-lg text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 transition-colors min-h-[44px] touch-manipulation">
                            <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                            View
                        </button>
                        <a href="{{ url('/admin/starlinks/'.$starlink->id.'/edit') }}" class="inline-flex flex-1 sm:flex-none items-center justify-center px-3 py-2 rounded-lg text-sm font-medium text-indigo-700 bg-indigo-50 hover:bg-indigo-100 transition-colors min-h-[44px] touch-manipulation">
                            <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                            Edit
                        </a>
                        <form action="{{ url('/admin/starlinks/'.$starlink->id) }}" method="POST" class="inline-flex flex-1 sm:flex-none" onsubmit="return confirm('Remove this Starlink device?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="w-full inline-flex items-center justify-center px-3 py-2 rounded-lg text-sm font-medium text-red-700 bg-red-50 hover:bg-red-100 transition-colors min-h-[44px] touch-manipulation">
                                <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                Remove
                            </button>
                        </form>
                    </div>
                </div>
            @empty
                <div class="px-4 py-16 text-center">
                    <div class="flex flex-col items-center">
                        <div class="w-14 h-14 rounded-full bg-gray-100 flex items-center justify-center mb-4">
                            <svg class="w-7 h-7 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.141 0M1.394 9.393c5.857-5.857 15.355-5.857 21.213 0"></path></svg>
                        </div>
                        <p class="text-gray-900 font-medium">No Starlink devices yet</p>
                        <p class="text-sm text-gray-500 mt-1 max-w-sm px-4">Add a device to link it to an account and store Starlink details.</p>
                        <a href="{{ url('/admin/starlinks/create') }}" class="mt-4 inline-flex items-center px-4 py-2.5 border border-transparent rounded-lg text-sm font-medium text-white bg-indigo-600 hover:bg-indigo-700 transition-colors min-h-[44px] touch-manipulation">
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                            Add Starlink
                        </a>
                    </div>
                </div>
            @endforelse
        </div>

        {{-- Desktop: table --}}
        <div class="hidden md:block overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th scope="col" class="px-4 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Account / Email</th>
                        <th scope="col" class="px-4 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Starlink ID</th>
                        <th scope="col" class="px-4 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider hidden lg:table-cell">Kit No.</th>
                        <th scope="col" class="px-4 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider hidden lg:table-cell">Office / Location</th>
                        <th scope="col" class="px-4 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider hidden xl:table-cell">Client Name</th>
                        <th scope="col" class="px-4 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider hidden xl:table-cell">Start Date</th>
                        <th scope="col" class="px-4 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Advance until</th>
                        <th scope="col" class="px-4 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider hidden lg:table-cell">Plan</th>
                        <th scope="col" class="px-4 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                        <th scope="col" class="px-4 sm:px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @forelse($starlinks as $starlink)
                        @php
                            $groupLeaderId = $starlink->replacement_group_id ?? null;
                            $isGrouped = $groupLeaderId && (($replacementGroupSummaries[$groupLeaderId]['count'] ?? 0) > 1);
                            $advanceExpiringSoon = $starlink->isAdvancePaymentExpiringSoon();
                            $advanceOver = $starlink->isAdvancePaymentOver();
                            $rowClass = $advanceOver
                                ? 'bg-amber-50 hover:bg-amber-100/80'
                                : ($advanceExpiringSoon
                                    ? 'bg-red-50 hover:bg-red-100/70'
                                    : ($isGrouped ? 'bg-sky-50/40 hover:bg-gray-50/50' : 'hover:bg-gray-50/50'));
                            $rowBorder = $advanceOver ? 'border-l-4 border-amber-400' : ($advanceExpiringSoon ? 'border-l-4 border-red-500' : '');
                        @endphp
                        <tr class="transition-colors {{ $rowClass }} {{ $rowBorder }}" title="{{ $advanceOver ? 'Advance payment until is over' : ($advanceExpiringSoon ? 'Advance payment ending within 1 month — next billing approaching' : '') }}">
                            <td class="px-4 sm:px-6 py-4">
                                <div>
                                    <p class="text-sm font-medium text-gray-900 truncate max-w-[200px] lg:max-w-xs">{{ $starlink->account_linked_email ?: ($starlink->linkedAccount->email ?? '—') }}</p>
                                    @if($starlink->linkedAccount && $starlink->linkedAccount->name)
                                        <p class="text-xs text-gray-500 truncate max-w-[200px] lg:max-w-xs">{{ $starlink->linkedAccount->name }}</p>
                                    @endif
                                    @include('admin.starlinks.partials.replacement-group-links', ['starlink' => $starlink, 'replacementGroupSummaries' => $replacementGroupSummaries ?? []])
                                    @if($advanceOver)
                                        <p class="mt-1 text-xs font-semibold text-amber-800">Advance over</p>
                                    @elseif($advanceExpiringSoon)
                                        <p class="mt-1 text-xs font-semibold text-red-700">Next billing soon</p>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 sm:px-6 py-4">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="text-sm text-gray-600 font-mono">{{ $starlink->starlink_id ?: '—' }}</span>
                                    @php $overdueCount = $overdueCounts[$starlink->id] ?? 0; @endphp
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium {{ $overdueCount > 0 ? 'bg-amber-100 text-amber-800' : 'bg-gray-100 text-gray-500' }}" title="{{ $overdueCount > 0 ? $overdueCount . ' billing cycle(s) overdue (unpaid)' : 'No overdue cycles' }}">{{ $overdueCount }}</span>
                                </div>
                            </td>
                            <td class="px-4 sm:px-6 py-4 text-sm text-gray-600 font-mono hidden lg:table-cell">
                                {{ $starlink->kit_number ?: '—' }}
                            </td>
                            <td class="px-4 sm:px-6 py-4 text-sm text-gray-600 hidden lg:table-cell max-w-[160px] truncate" title="{{ $starlink->office_location ?? '' }}">
                                {{ $starlink->office_location ? Str::limit($starlink->office_location, 22) : '—' }}
                            </td>
                            <td class="px-4 sm:px-6 py-4 text-sm text-gray-600 hidden xl:table-cell max-w-[140px] truncate" title="{{ $starlink->municipality ?? '' }}">
                                {{ $starlink->municipality ? Str::limit($starlink->municipality, 18) : '—' }}
                            </td>
                            <td class="px-4 sm:px-6 py-4 text-sm text-gray-600 hidden xl:table-cell whitespace-nowrap">
                                {{ $starlink->start_date ? \Illuminate\Support\Carbon::parse($starlink->start_date)->format('M d, Y') : '—' }}
                            </td>
                            <td class="px-4 sm:px-6 py-4 whitespace-nowrap">
                                @if($starlink->advance_payment_until)
                                    <span class="text-sm {{ $advanceOver ? 'text-amber-800 font-semibold' : ($advanceExpiringSoon ? 'text-red-700 font-semibold' : 'text-gray-700') }}">
                                        {{ $starlink->advance_payment_until->format('M d, Y') }}
                                    </span>
                                    @if($advanceOver)
                                        <span class="mt-0.5 inline-flex items-center px-1.5 py-0.5 rounded text-[11px] font-medium bg-amber-200 text-amber-900">Over</span>
                                    @elseif($advanceExpiringSoon)
                                        <span class="mt-0.5 block text-[11px] font-medium text-red-600">Expiring ≤ 1 mo</span>
                                    @endif
                                @else
                                    <span class="text-gray-400 text-sm">—</span>
                                @endif
                            </td>
                            <td class="px-4 sm:px-6 py-4 whitespace-nowrap hidden lg:table-cell">
                                @if($starlink->plan)
                                    <span class="text-sm text-gray-700">{{ $starlink->plan }}</span>
                                @else
                                    <span class="text-gray-400">—</span>
                                @endif
                            </td>
                            <td class="px-4 sm:px-6 py-4 whitespace-nowrap">
                                @if($starlink->status)
                                    @php
                                        $statusLower = strtolower($starlink->status);
                                        $statusClass = $statusLower === 'active' ? 'bg-emerald-100 text-emerald-800' : ($statusLower === 'inactive' ? 'bg-gray-100 text-gray-700' : 'bg-amber-100 text-amber-800');
                                    @endphp
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $statusClass }}">{{ $starlink->status }}</span>
                                @else
                                    <span class="text-gray-400 text-sm">—</span>
                                @endif
                            </td>
                            <td class="px-4 sm:px-6 py-4 whitespace-nowrap text-right">
                                <div class="flex items-center justify-end gap-1 lg:gap-2">
                                    <button type="button" @click.prevent="openView({{ $starlink->id }})" class="inline-flex items-center px-2.5 py-1.5 rounded-lg text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 transition-colors" title="View">
                                        <svg class="w-4 h-4 lg:mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                        <span class="hidden lg:inline">View</span>
                                    </button>
                                    <a href="{{ url('/admin/starlinks/'.$starlink->id.'/edit') }}" class="inline-flex items-center px-2.5 py-1.5 rounded-lg text-sm font-medium text-indigo-700 bg-indigo-50 hover:bg-indigo-100 transition-colors" title="Edit">
                                        <svg class="w-4 h-4 lg:mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                                        <span class="hidden lg:inline">Edit</span>
                                    </a>
                                    <form action="{{ url('/admin/starlinks/'.$starlink->id) }}" method="POST" class="inline" onsubmit="return confirm('Remove this Starlink device?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="inline-flex items-center px-2.5 py-1.5 rounded-lg text-sm font-medium text-red-700 bg-red-50 hover:bg-red-100 transition-colors" title="Remove">
                                            <svg class="w-4 h-4 lg:mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                            <span class="hidden lg:inline">Remove</span>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-4 sm:px-6 py-16 text-center">
                                <div class="flex flex-col items-center">
                                    <div class="w-14 h-14 rounded-full bg-gray-100 flex items-center justify-center mb-4">
                                        <svg class="w-7 h-7 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.141 0M1.394 9.393c5.857-5.857 15.355-5.857 21.213 0"></path></svg>
                                    </div>
                                    <p class="text-gray-900 font-medium">No Starlink devices yet</p>
                                    <p class="text-sm text-gray-500 mt-1 max-w-sm">Add a device to link it to an account and store Starlink details.</p>
                                    <a href="{{ url('/admin/starlinks/create') }}" class="mt-4 inline-flex items-center px-4 py-2.5 border border-transparent rounded-lg text-sm font-medium text-white bg-indigo-600 hover:bg-indigo-700 transition-colors">
                                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                                        Add Starlink
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($starlinks->hasPages())
            <div class="px-4 sm:px-6 py-4 border-t border-gray-200 bg-gray-50/50 overflow-x-auto">
                {{ $starlinks->links() }}
            </div>
        @endif
    </div>

    {{-- View details modal --}}
    <div x-show="open" x-cloak class="fixed inset-0 z-[100] overflow-y-auto" aria-modal="true" role="dialog">
        <div class="flex min-h-full items-end sm:items-center justify-center p-0 sm:p-4">
            <div class="fixed inset-0 bg-gray-500/75 transition-opacity" @click="open = false" aria-hidden="true"></div>
            <div class="relative bg-white rounded-t-2xl sm:rounded-xl shadow-xl w-full sm:max-w-4xl max-h-[92vh] sm:max-h-[90vh] overflow-hidden flex flex-col">
                <div class="px-4 sm:px-8 py-4 sm:py-5 border-b border-gray-200 flex-shrink-0">
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="text-lg sm:text-xl font-semibold text-gray-900">Starlink device details</h3>
                        <button type="button" @click="open = false" class="p-2 rounded-lg text-gray-400 hover:text-red-600 hover:bg-red-100 touch-manipulation">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                        </button>
                    </div>
                </div>
                <div class="p-4 sm:p-8 overflow-y-auto flex-1">
                    <p x-show="loading" class="py-4 text-sm text-gray-500 text-center">Loading…</p>
                    <p x-show="errorMessage" x-text="errorMessage" class="text-sm sm:text-base text-red-600 py-4 break-words"></p>
                    <dl x-show="!loading && !errorMessage && device" class="grid grid-cols-1 sm:grid-cols-2 gap-4 sm:gap-5">
                        <div><dt class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Account / Email</dt><dd class="mt-1.5 text-sm sm:text-base text-gray-900 break-words" x-text="device.account_display || '—'"></dd></div>
                        <div><dt class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Starlink ID</dt><dd class="mt-1.5 text-sm sm:text-base text-gray-900 font-mono flex flex-wrap items-center gap-2 break-all"><span x-text="device.starlink_id || '—'"></span><span x-show="device.overdue_billing_count > 0" class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-amber-100 text-amber-800" x-text="'×' + (device.overdue_billing_count || 0) + ' overdue'"></span></dd></div>
                        <div><dt class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Serial number</dt><dd class="mt-1.5 text-sm sm:text-base text-gray-900 break-all" x-text="device.serial_number || '—'"></dd></div>
                        <div><dt class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Kit number</dt><dd class="mt-1.5 text-sm sm:text-base text-gray-900 break-all" x-text="device.kit_number || '—'"></dd></div>
                        <div><dt class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Router ID</dt><dd class="mt-1.5 text-sm sm:text-base text-gray-900 break-all" x-text="device.router_id || '—'"></dd></div>
                        <div><dt class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">SSID</dt><dd class="mt-1.5 text-sm sm:text-base text-gray-900 break-words" x-text="device.ssid || '—'"></dd></div>
                        <div class="sm:col-span-2"><dt class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">WiFi password</dt><dd class="mt-1.5 text-sm sm:text-base text-gray-900 font-mono" x-text="device.wifi_password ? '••••••••' : '—'"></dd></div>
                        <div><dt class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Office / location</dt><dd class="mt-1.5 text-sm sm:text-base text-gray-900 break-words" x-text="device.office_location || '—'"></dd></div>
                        <div><dt class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Client Name</dt><dd class="mt-1.5 text-sm sm:text-base text-gray-900 break-words" x-text="device.municipality || '—'"></dd></div>
                        <div><dt class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Start date</dt><dd class="mt-1.5 text-sm sm:text-base text-gray-900" x-text="device.start_date_formatted || '—'"></dd></div>
                        <div>
                            <dt class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Advance payment until</dt>
                            <dd class="mt-1.5 text-sm sm:text-base" :class="device.advance_payment_over ? 'text-amber-800 font-semibold' : (device.advance_payment_expiring_soon ? 'text-red-700 font-semibold' : 'text-gray-900')">
                                <span x-text="device.advance_payment_until_formatted || '—'"></span>
                                <span x-show="device.advance_payment_over" class="ml-2 inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-amber-200 text-amber-900">Over</span>
                                <span x-show="device.advance_payment_expiring_soon && !device.advance_payment_over" class="ml-2 inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-red-100 text-red-800">Expiring soon · next billing</span>
                            </dd>
                        </div>
                        <div><dt class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Last paid date</dt><dd class="mt-1.5 text-sm sm:text-base text-gray-900" x-text="device.last_paid_date_formatted || '—'"></dd></div>
                        <div><dt class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Next billing date</dt><dd class="mt-1.5 text-sm sm:text-base text-gray-900" x-text="device.next_billing_date_formatted || '—'"></dd></div>
                        <div><dt class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">PO No.</dt><dd class="mt-1.5 text-sm sm:text-base text-gray-900 break-words" x-text="device.po_no || '—'"></dd></div>
                        <div><dt class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Contact email</dt><dd class="mt-1.5 text-sm sm:text-base text-gray-900 break-all" x-text="device.contact_email || '—'"></dd></div>
                        <div><dt class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Plan</dt><dd class="mt-1.5 text-sm sm:text-base text-gray-900 break-words" x-text="device.plan || '—'"></dd></div>
                        <div><dt class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Status</dt><dd class="mt-1.5"><span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium" :class="(device.status || '').toLowerCase() === 'active' ? 'bg-emerald-100 text-emerald-800' : (device.status || '').toLowerCase() === 'inactive' ? 'bg-gray-100 text-gray-700' : 'bg-amber-100 text-amber-800'" x-text="device.status || '—'"></span></dd></div>
                        <div><dt class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Replaced / retired</dt><dd class="mt-1.5 text-sm sm:text-base text-gray-900" x-text="device.replaced_at_formatted || '—'"></dd></div>
                        <div class="sm:col-span-2"><dt class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Replacement note</dt><dd class="mt-1.5 text-sm sm:text-base text-gray-900 break-words" x-text="device.replacement_note || '—'"></dd></div>
                        <div class="sm:col-span-2" x-show="device.linked_devices && device.linked_devices.length">
                            <dt class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">Linked replacement devices</dt>
                            <dd class="mt-2 flex flex-wrap gap-2">
                                <template x-for="linked in (device.linked_devices || [])" :key="linked.id">
                                    <button type="button" @click.prevent="openView(linked.id)" class="inline-flex items-center px-3 py-1.5 rounded-lg text-xs sm:text-sm font-medium text-sky-800 bg-sky-50 hover:bg-sky-100 border border-sky-200 transition-colors touch-manipulation">
                                        <span x-text="linked.starlink_id || linked.serial_number || ('#' + linked.id)"></span>
                                        <span x-show="linked.status" class="ml-1.5 text-sky-600" x-text="'(' + linked.status + ')'"></span>
                                    </button>
                                </template>
                            </dd>
                        </div>
                        <div class="sm:col-span-2"><dt class="text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider">End user email</dt><dd class="mt-1.5 text-sm sm:text-base text-gray-900 break-all" x-text="device.end_user_email || '—'"></dd></div>
                    </dl>
                </div>
                <div class="px-4 sm:px-8 py-4 sm:py-5 border-t border-gray-200 bg-gray-50/50 flex-shrink-0 flex flex-col-reverse sm:flex-row justify-end gap-3">
                    <button type="button" @click="open = false" class="inline-flex items-center justify-center px-5 py-2.5 rounded-lg text-sm sm:text-base font-medium text-gray-700 bg-white border border-gray-300 hover:bg-gray-50 w-full sm:w-auto min-h-[48px] sm:min-h-0 touch-manipulation">Close</button>
                    <template x-if="device">
                        <a :href="'/admin/starlinks/' + device.id + '/edit'" class="inline-flex items-center justify-center px-5 py-2.5 rounded-lg text-sm sm:text-base font-medium text-white bg-indigo-600 hover:bg-indigo-700 w-full sm:w-auto min-h-[48px] sm:min-h-0 touch-manipulation">Edit device</a>
                    </template>
                </div>
            </div>
        </div>
    </div>
</div>

@section('scripts')
<script>
document.addEventListener('alpine:init', function() {
    Alpine.data('starlinkViewModal', function() {
        return {
            open: false,
            loading: false,
            device: null,
            errorMessage: null,
            openView(id) {
                this.open = true;
                this.loading = true;
                this.device = null;
                this.errorMessage = null;
                var self = this;
                fetch('{{ url("/admin/starlinks") }}/' + id, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin'
                })
                    .then(function(r) {
                        if (!r.ok) throw new Error('Request failed');
                        return r.json();
                    })
                    .then(function(d) {
                        self.device = d;
                        self.loading = false;
                    })
                    .catch(function() {
                        self.loading = false;
                        self.errorMessage = 'Could not load device details.';
                    });
            }
        };
    });
});
</script>
@endsection
@endsection
