@extends('layouts.user')

@section('page-title', 'My Profile')

@section('content')
<x-user-page-shell fluid class="space-y-4 sm:space-y-5">
    <x-user-page-header title="My Profile" subtitle="Manage your profile information and photos">
        <x-slot:icon>
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
        </x-slot:icon>
        <x-slot:actions>
            <x-user-header-btn-primary href="{{ url('/profile/edit') }}">
                <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                Edit profile
            </x-user-header-btn-primary>
        </x-slot:actions>
    </x-user-page-header>

    <x-user-surface-card class="overflow-visible">
        <!-- Cover Photo Section -->
        <div class="relative h-48 sm:h-56 lg:h-64 overflow-visible rounded-t-lg">
            <div class="absolute inset-0 overflow-hidden rounded-t-lg bg-gradient-to-br from-slate-700 via-indigo-800 to-indigo-950">
            @if($user->hasCoverPhoto())
                <img src="{{ $user->getCoverPhotoUrl() }}"
                     alt="Cover Photo"
                     class="w-full h-full object-cover">
            @else
                <div class="w-full h-full bg-gradient-to-br from-slate-700 via-indigo-800 to-indigo-950 flex items-center justify-center">
                    <div class="text-center text-white">
                        <svg class="w-16 h-16 mx-auto mb-2 opacity-50" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                        </svg>
                        <p class="text-sm opacity-75">No cover photo</p>
                    </div>
                </div>
            @endif
            </div>

            <!-- Profile Picture Overlay -->
            <div class="absolute -bottom-16 left-6 z-10 overflow-visible">
                <div class="story-bar-self-wrap">
                    <x-profile-avatar
                        :user="$user"
                        size="xl"
                        :has-story="$selfHasStory"
                        :clickable="true"
                        :story-user-id="$user->id" />
                    <button type="button"
                            onclick="event.stopPropagation(); window.StoryUI && window.StoryUI.openCreateModal()"
                            class="absolute bottom-0 right-0 translate-x-1/4 translate-y-1/4 w-8 h-8 rounded-full bg-indigo-600 text-white border-2 border-white flex items-center justify-center shadow-md hover:bg-indigo-700 z-10"
                            title="Add to your story">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v12m6-6H6"></path>
                        </svg>
                    </button>
                    <div class="absolute bottom-2 left-2 w-6 h-6 bg-green-400 border-2 border-white rounded-full z-10"></div>
                </div>
            </div>
        </div>

        <!-- Profile Content -->
        <div class="pt-20 pb-6 px-6">
            <!-- User Info -->
            <div class="mb-6">
                <div class="flex items-center gap-2 mb-2 min-w-0">
                    <x-user-name :user="$user" :size="14" badge-class="verified-badge--profile" as="h2" class="text-2xl font-bold text-gray-900" />
                </div>
                <p class="text-gray-600 mb-4">{{ $user->email }}</p>

                @if($user->university)
                    <div class="flex items-center text-gray-500 mb-4">
                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                        </svg>
                        <span class="text-sm">{{ $user->university->name }}</span>
                    </div>
                @endif

                <!-- Bio Section -->
                @if($user->bio)
                    <div class="bg-gray-50 rounded-lg p-4 mb-6">
                        <h3 class="text-sm font-medium text-gray-900 mb-2">About Me</h3>
                        <p class="text-gray-700 leading-relaxed">{{ $user->bio }}</p>
                    </div>
                @else
                    <div class="bg-gray-50 rounded-lg p-4 mb-6">
                        <div class="text-center text-gray-500">
                            <svg class="w-8 h-8 mx-auto mb-2 opacity-50" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                            </svg>
                            <p class="text-sm">No bio added yet</p>
                        </div>
                    </div>
                @endif

                @if($user->isStaffMember())
                <div class="bg-gray-50 rounded-lg p-4 mb-6">
                    <h3 class="text-sm font-medium text-gray-900 mb-3">Employment Details</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                        @if($user->isEmployee())
                        <div>
                            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Gender</p>
                            <p class="mt-1 text-gray-900">{{ $user->gender_label }}</p>
                        </div>
                        @endif
                        <div>
                            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Date Hired</p>
                            <p class="mt-1 text-gray-900">{{ $user->date_hired?->format('F j, Y') ?: '—' }}</p>
                        </div>
                        <div>
                            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">TIN</p>
                            <p class="mt-1 text-gray-900">{{ $user->tin ?: '—' }}</p>
                        </div>
                        <div>
                            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">SSS</p>
                            <p class="mt-1 text-gray-900">{{ $user->sss_number ?: '—' }}</p>
                        </div>
                        <div>
                            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">HDMF</p>
                            <p class="mt-1 text-gray-900">{{ $user->hdmf_number ?: '—' }}</p>
                        </div>
                        <div>
                            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">PHIC</p>
                            <p class="mt-1 text-gray-900">{{ $user->phic_number ?: '—' }}</p>
                        </div>
                    </div>
                </div>
                @endif

                <!-- E-Signature -->
                <div class="bg-gray-50 rounded-lg p-4 mb-6">
                    <h3 class="text-sm font-medium text-gray-900 mb-3">E-Signature</h3>
                    @if($user->hasESignature())
                        <div class="inline-block rounded-lg border border-gray-200 bg-white p-4">
                            <img src="{{ $user->getESignatureUrl() }}"
                                 alt="E-Signature"
                                 class="max-h-28 max-w-sm object-contain">
                        </div>
                    @else
                        <div class="text-center text-gray-500 py-4">
                            <svg class="w-8 h-8 mx-auto mb-2 opacity-50" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
                            </svg>
                            <p class="text-sm">No e-signature uploaded</p>
                            <a href="{{ url('/profile/edit') }}" class="text-sm text-indigo-600 hover:text-indigo-800 mt-1 inline-block">Upload on Edit Profile</a>
                        </div>
                    @endif
                </div>

                @if($user->isStaffMember())
                <div class="bg-gray-50 rounded-lg p-4 mb-6">
                    <h3 class="text-sm font-medium text-gray-900 mb-3">P12 Digital Certificate</h3>
                    @if($user->hasP12Certificate())
                        <div class="flex items-center gap-3 text-green-700">
                            <svg class="w-8 h-8 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                            </svg>
                            <div>
                                <p class="text-sm font-medium">Certificate on file</p>
                                <p class="text-xs text-gray-500 mt-0.5">Used for digitally signing employee documents.</p>
                            </div>
                        </div>
                    @else
                        <div class="text-center text-gray-500 py-4">
                            <svg class="w-8 h-8 mx-auto mb-2 opacity-50" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                            </svg>
                            <p class="text-sm">No P12 certificate uploaded</p>
                            <a href="{{ url('/profile/edit') }}" class="text-sm text-indigo-600 hover:text-indigo-800 mt-1 inline-block">Upload on Edit Profile</a>
                        </div>
                    @endif
                </div>
                @endif
            </div>

            @if($user->canAccessQrCode())
            <!-- QR Code Section -->
            <div class="bg-gradient-to-r from-indigo-50 to-purple-50 rounded-lg p-6 mb-6 border border-indigo-200">
                <div class="flex flex-col sm:flex-row items-center sm:items-start gap-6">
                    <div class="flex-shrink-0">
                        @php
                            $user->generateQrCodeId();
                        @endphp
                        <div class="bg-white p-4 rounded-lg shadow-md border-2 border-indigo-300">
                            <div class="w-48 h-48 flex items-center justify-center">
                                {!! $user->getQrCodeSvg(200) !!}
                            </div>
                        </div>
                    </div>
                    <div class="flex-1 text-center sm:text-left">
                        <h3 class="text-lg font-semibold text-gray-900 mb-2 flex items-center justify-center sm:justify-start">
                            <svg class="w-5 h-5 mr-2 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"></path>
                            </svg>
                            My QR Code
                        </h3>
                        <p class="text-sm text-gray-600 mb-4">Share this QR code to let others easily identify you</p>
                        <div class="bg-white rounded-lg p-3 border border-gray-200 inline-block">
                            <p class="text-xs text-gray-500 mb-1">QR Code ID</p>
                            <p class="text-lg font-mono font-bold text-indigo-600">{{ $user->qr_code_id }}</p>
                        </div>
                    </div>
                </div>
            </div>
            @endif

            <!-- Stats Section -->
            <div class="mb-6 grid grid-cols-1 gap-3 sm:grid-cols-3 sm:gap-4">
                <div class="rounded-xl border border-slate-200/90 bg-slate-50/80 p-4 text-center ring-1 ring-slate-900/[0.03]">
                    <div class="text-2xl font-semibold tabular-nums text-indigo-700">{{ $user->getTotalScore() }}</div>
                    <div class="text-xs font-medium uppercase tracking-wide text-slate-500">Total points</div>
                </div>
                <div class="rounded-xl border border-slate-200/90 bg-slate-50/80 p-4 text-center ring-1 ring-slate-900/[0.03]">
                    <div class="text-2xl font-semibold tabular-nums text-slate-900">{{ $user->getRank() }}</div>
                    <div class="text-xs font-medium uppercase tracking-wide text-slate-500">Current rank</div>
                </div>
                <div class="rounded-xl border border-slate-200/90 bg-slate-50/80 p-4 text-center ring-1 ring-slate-900/[0.03]">
                    <div class="text-2xl font-semibold tabular-nums text-slate-900">{{ $user->friends()->count() }}</div>
                    <div class="text-xs font-medium uppercase tracking-wide text-slate-500">Friends</div>
                </div>
            </div>

            <div class="flex flex-col gap-3 sm:flex-row">
                <x-user-btn-primary href="{{ url('/profile/edit') }}">Edit profile</x-user-btn-primary>
                <x-user-btn-secondary href="{{ url('/user-chat') }}">Start chat</x-user-btn-secondary>
            </div>
        </div>
    </x-user-surface-card>

    <x-user-dashboard-section title="Friends & requests" description="Search for colleagues, manage requests, and grow your network." eyebrow="Network" class="!overflow-visible">
        <div class="-mx-1 sm:mx-0">
            <!-- Search for Friends -->
            <div class="mb-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <svg class="h-5 w-5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                            </svg>
                        </div>
                        <div class="ml-2">
                            <h4 class="text-sm font-medium text-gray-900">Find New Friends</h4>
                            <p class="text-xs text-gray-500">Search by name or email. You can add friends or message someone anonymously while still seeing their real name here.</p>
                        </div>
                    </div>
                    <div class="flex-1 max-w-md">
                        <div class="relative z-30">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <svg class="h-4 w-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                                </svg>
                            </div>
                            <input type="text"
                                   id="friend-search"
                                   placeholder="Search by full name, email..."
                                   class="block w-full pl-9 pr-10 py-2 border border-gray-300 rounded-md leading-5 bg-white placeholder-gray-500 focus:outline-none focus:placeholder-gray-400 focus:ring-1 focus:ring-indigo-500 focus:border-indigo-500 text-sm transition-all duration-200"
                                   autocomplete="off">
                            <button type="button" id="clear-search" class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-gray-600 hidden">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                                </svg>
                            </button>
                            {{-- Fixed positioning is applied in JS so parent overflow cannot clip results --}}
                            <div id="search-results" class="fixed z-[200] hidden max-h-80 overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-xl">
                                <!-- Search results will be populated here -->
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pending Requests -->
            @if($pendingRequests->count() > 0)
                <div class="mb-6">
                    <h4 class="text-sm font-semibold text-gray-900 mb-3 flex items-center">
                        <svg class="w-4 h-4 mr-2 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        Pending Requests
                        <span class="ml-2 bg-yellow-100 text-yellow-800 text-xs font-medium px-2 py-0.5 rounded-full">
                            {{ $pendingRequests->count() }}
                        </span>
                    </h4>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        @foreach($pendingRequests as $request)
                            <div class="bg-gradient-to-r from-yellow-50 to-orange-50 border border-yellow-200 rounded-lg p-3 hover:shadow-md transition-all duration-200"
                                 data-friend-list-item data-search-text="{{ strtolower(trim($request->user->name.' '.$request->user->email.' '.($request->user->department?->name ?? ''))) }}">
                                <div class="flex items-center space-x-3">
                                    <div class="flex-shrink-0">
                                        <img src="{{ $request->user->getProfilePictureUrl() }}"
                                             alt="{{ $request->user->name }}"
                                             class="w-10 h-10 rounded-full object-cover border-2 border-white shadow-sm bg-indigo-100">
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="text-sm font-medium text-gray-900 truncate"><x-user-name :user="$request->user" /></p>
                                        <p class="text-xs text-gray-500 truncate">{{ $request->user->email }}</p>
                                    </div>
                                    <div class="flex flex-col space-y-1">
                                        @if($request->status === 'accepted')
                                            <a href="{{ url('/user-chat') }}?friend={{ $request->user->id }}"
                                               class="bg-indigo-500 text-white px-3 py-1 rounded-md text-xs font-medium hover:bg-indigo-600 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-colors duration-200 text-center">
                                                Chat
                                            </a>
                                        @else
                                            <button onclick="acceptRequest({{ $request->id }})"
                                                    class="bg-green-500 text-white px-3 py-1 rounded-md text-xs font-medium hover:bg-green-600 focus:outline-none focus:ring-2 focus:ring-green-500 transition-colors duration-200">
                                                Accept
                                            </button>
                                            <button onclick="rejectRequest({{ $request->id }})"
                                                    class="bg-red-500 text-white px-3 py-1 rounded-md text-xs font-medium hover:bg-red-600 focus:outline-none focus:ring-2 focus:ring-red-500 transition-colors duration-200">
                                                Reject
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <!-- Sent Requests -->
            @if($sentRequests->count() > 0)
                <div class="mb-6">
                    <h4 class="text-sm font-semibold text-gray-900 mb-3 flex items-center">
                        <svg class="w-4 h-4 mr-2 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"></path>
                        </svg>
                        Sent Requests
                        <span class="ml-2 bg-blue-100 text-blue-800 text-xs font-medium px-2 py-0.5 rounded-full">
                            {{ $sentRequests->count() }}
                        </span>
                    </h4>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        @foreach($sentRequests as $request)
                            <div class="bg-gradient-to-r from-blue-50 to-indigo-50 border border-blue-200 rounded-lg p-3 hover:shadow-md transition-all duration-200"
                                 data-friend-list-item data-search-text="{{ strtolower(trim($request->friend->name.' '.$request->friend->email.' '.($request->friend->department?->name ?? ''))) }}">
                                <div class="flex items-center space-x-3">
                                    <div class="flex-shrink-0">
                                        <img src="{{ $request->friend->getProfilePictureUrl() }}"
                                             alt="{{ $request->friend->name }}"
                                             class="w-10 h-10 rounded-full object-cover border-2 border-white shadow-sm bg-indigo-100">
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="text-sm font-medium text-gray-900 truncate"><x-user-name :user="$request->friend" /></p>
                                        <p class="text-xs text-gray-500 truncate">{{ $request->friend->email }}</p>
                                        <p class="text-xs {{ $request->status === 'accepted' ? 'text-green-600' : 'text-blue-600' }} font-medium">
                                            {{ $request->status === 'accepted' ? 'Accepted' : 'Pending' }}
                                        </p>
                                    </div>
                                    <div class="flex flex-col">
                                        @if($request->status === 'accepted')
                                            <a href="{{ url('/user-chat') }}?friend={{ $request->friend->id }}"
                                               class="bg-indigo-500 text-white px-3 py-1 rounded-md text-xs font-medium hover:bg-indigo-600 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-colors duration-200 text-center">
                                                Chat
                                            </a>
                                        @else
                                            <button onclick="cancelRequest({{ $request->id }})"
                                                    class="bg-red-500 text-white px-3 py-1 rounded-md text-xs font-medium hover:bg-red-600 focus:outline-none focus:ring-2 focus:ring-red-500 transition-colors duration-200">
                                                Cancel
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <!-- Friends List -->
            <div>
                <h4 class="text-sm font-semibold text-gray-900 mb-3 flex items-center">
                    <svg class="w-4 h-4 mr-2 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                    </svg>
                    My Friends
                    <span class="ml-2 bg-green-100 text-green-800 text-xs font-medium px-2 py-0.5 rounded-full">
                        {{ $allFriends->count() }}
                    </span>
                </h4>
                @if($allFriends->count() > 0)
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        @foreach($allFriends as $friend)
                            <div class="bg-gradient-to-r from-green-50 to-emerald-50 border border-green-200 rounded-lg p-3 hover:shadow-md transition-all duration-200 group"
                                 data-friend-list-item data-search-text="{{ strtolower(trim($friend->name.' '.$friend->email.' '.($friend->department?->name ?? ''))) }}">
                                <div class="flex items-center space-x-3">
                                    <div class="flex-shrink-0">
                                        @php($friendRing = $storyRingMap[$friend->id] ?? ['has_story' => false, 'has_unviewed' => false])
                                        <x-profile-avatar
                                            :user="$friend"
                                            size="sm"
                                            :has-story="$friendRing['has_story']"
                                            :has-unviewed="$friendRing['has_unviewed']"
                                            :clickable="$friendRing['has_story']"
                                            :story-user-id="$friend->id" />
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="text-sm font-medium text-gray-900 truncate"><x-user-name :user="$friend" /></p>
                                        <p class="text-xs text-gray-500 truncate">{{ $friend->email }}</p>
                                        <div class="flex items-center mt-1">
                                            <div class="w-2 h-2 bg-green-400 rounded-full mr-2"></div>
                                            <span class="text-xs text-gray-500">Online</span>
                                        </div>
                                    </div>
                                    <div class="flex flex-col space-y-1">
                                        <a href="{{ url('/user-chat') }}?friend={{ $friend->id }}"
                                           class="bg-indigo-500 text-white px-3 py-1 rounded-md text-xs font-medium hover:bg-indigo-600 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-colors duration-200">
                                            Chat
                                        </a>
                                        <button onclick="removeFriend({{ $friend->id }})"
                                                class="bg-red-500 text-white px-3 py-1 rounded-md text-xs font-medium hover:bg-red-600 focus:outline-none focus:ring-2 focus:ring-red-500 transition-colors duration-200">
                                            Unfriend
                                        </button>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="text-center py-8">
                        <div class="w-20 h-20 mx-auto bg-gradient-to-br from-green-100 to-emerald-100 rounded-full flex items-center justify-center mb-4">
                            <svg class="w-10 h-10 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                            </svg>
                        </div>
                        <h3 class="text-sm font-medium text-gray-900 mb-1">No friends yet</h3>
                        <p class="text-xs text-gray-500 mb-4">Start building your network by searching for users above.</p>
                    </div>
                @endif
            </div>
        </div>
    </x-user-dashboard-section>
</x-user-page-shell>

<!-- Toast Notification -->
<x-toast />

<!-- Loading Overlay -->
<div id="loading-overlay" class="hidden fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50">
    <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-md bg-white">
        <div class="mt-3 text-center">
            <div class="mx-auto flex items-center justify-center h-12 w-12 rounded-full bg-indigo-100">
                <svg class="animate-spin h-6 w-6 text-indigo-600" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
            </div>
            <h3 class="text-lg font-medium text-gray-900 mt-2">Processing...</h3>
            <p class="text-sm text-gray-500 mt-1">Please wait while we process your request.</p>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    let searchTimeout;
    const friendSearchUrl = @json(route('friends.search'));

    function placeFriendSearchResults() {
        const input = document.getElementById('friend-search');
        const results = document.getElementById('search-results');
        if (!input || !results || results.classList.contains('hidden')) {
            return;
        }

        const rect = input.getBoundingClientRect();
        const gap = 8;
        const width = Math.max(rect.width, Math.min(window.innerWidth - 16, window.innerWidth < 640 ? 320 : 448));
        let left = rect.left;
        if (left + width > window.innerWidth - 8) {
            left = Math.max(8, window.innerWidth - width - 8);
        }
        if (left < 8) {
            left = 8;
        }

        const spaceBelow = window.innerHeight - rect.bottom - gap - 8;
        const spaceAbove = rect.top - gap - 8;
        const preferAbove = spaceBelow < 200 && spaceAbove > spaceBelow;
        const available = preferAbove ? spaceAbove : spaceBelow;
        const maxHeight = Math.max(160, Math.min(320, available));
        const top = preferAbove
            ? Math.max(8, rect.top - maxHeight - gap)
            : rect.bottom + gap;

        results.style.top = top + 'px';
        results.style.left = left + 'px';
        results.style.width = width + 'px';
        results.style.maxHeight = maxHeight + 'px';
    }

    function showFriendSearchResults() {
        const results = document.getElementById('search-results');
        if (!results) {
            return;
        }
        results.classList.remove('hidden');
        placeFriendSearchResults();
    }

    function hideFriendSearchResults() {
        const results = document.getElementById('search-results');
        if (!results) {
            return;
        }
        results.classList.add('hidden');
    }
    const anonymousChatStartUrl = @json(route('anonymous-chat.start'));

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text ?? '';
        return div.innerHTML;
    }

    function filterFriendListCards(query) {
        const needle = query.trim().toLowerCase();
        document.querySelectorAll('[data-friend-list-item]').forEach((card) => {
            const haystack = (card.getAttribute('data-search-text') || card.textContent || '').toLowerCase();
            const show = needle === '' || haystack.includes(needle);
            card.classList.toggle('hidden', !show);
        });
    }

    function renderSearchResults(users, resultsDiv) {
        if (!Array.isArray(users) || users.length === 0) {
            resultsDiv.innerHTML = `
                <div class="p-6 text-center">
                    <svg class="mx-auto h-12 w-12 text-gray-400 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                    <p class="text-gray-500 text-sm">No users found matching your search</p>
                    <p class="text-gray-400 text-xs mt-1">Try part of a full name, email, role, department, or university</p>
                </div>
            `;
            return;
        }

        resultsDiv.innerHTML = `
            <div class="p-2">
                <div class="text-xs text-gray-500 px-3 py-2 border-b border-gray-100">
                    Found ${users.length} user${users.length === 1 ? '' : 's'}
                </div>
                ${users.map(user => {
                    const rawName = user.full_name || user.name || '';
                    const name = escapeHtml(rawName);
                    const email = escapeHtml(user.email);
                    const university = user.university ? escapeHtml(String(user.university)) : '';
                    const safeAttrName = rawName.replace(/"/g, '&quot;');
                    const avatar = `<img src="${escapeHtml(user.profile_picture_url)}" alt="${name}" class="w-12 h-12 rounded-full object-cover border-2 border-gray-200 shadow-sm bg-indigo-100">`;
                    let action = '';
                    if (user.friendship_status === 'accepted') {
                        action = `
                            <div class="flex flex-col gap-1.5 items-stretch min-w-[7.5rem]">
                                <a href="{{ url('/user-chat') }}?friend=${user.id}" class="inline-flex items-center justify-center px-3 py-1.5 rounded-md text-xs font-medium bg-indigo-500 text-white hover:bg-indigo-600">Chat</a>
                                ${renderAnonymousChatButton(user)}
                            </div>
                        `;
                    } else if (user.friendship_status === 'pending') {
                        action = `
                            <div class="flex flex-col gap-1.5 items-stretch min-w-[7.5rem]">
                                <span class="inline-flex items-center justify-center px-2 py-1 rounded-full text-xs font-medium ${getStatusClass(user.friendship_status)}">${getStatusText(user.friendship_status)}</span>
                                ${renderAnonymousChatButton(user)}
                            </div>
                        `;
                    } else if (user.friendship_status === 'blocked') {
                        action = `<span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium ${getStatusClass(user.friendship_status)}">${getStatusText(user.friendship_status)}</span>`;
                    } else {
                        action = `
                            <div class="flex flex-col gap-1.5 items-stretch min-w-[7.5rem]">
                                <button type="button" class="js-add-friend inline-flex items-center justify-center px-3 py-1.5 rounded-md text-xs font-medium bg-indigo-500 text-white hover:bg-indigo-600" data-user-id="${user.id}" data-user-name="${safeAttrName}">Add Friend</button>
                                ${renderAnonymousChatButton(user)}
                            </div>
                        `;
                    }
                    return `
                        <div class="p-3 hover:bg-indigo-50 border-b border-gray-100 last:border-b-0">
                            <div class="flex items-center space-x-3">
                                <div class="flex-shrink-0">${avatar}</div>
                                <div class="flex-1 min-w-0">
                                    <p class="text-[10px] uppercase tracking-wide text-gray-400">Full name</p>
                                    <p class="font-semibold text-gray-900 truncate text-sm sm:text-base">${window.VerifiedBadgeUI ? window.VerifiedBadgeUI.nameHtml(rawName, user.profile_verified, 11) : name}</p>
                                    <p class="text-xs sm:text-sm text-gray-500 truncate">${email}</p>
                                    ${user.department ? `<p class="text-xs text-gray-400 truncate">${escapeHtml(String(user.department))}</p>` : ''}
                                    ${university ? `<p class="text-xs text-gray-400 truncate">${university}</p>` : ''}
                                </div>
                                <div class="flex-shrink-0">${action}</div>
                            </div>
                        </div>
                    `;
                }).join('')}
            </div>
        `;

        resultsDiv.querySelectorAll('.js-add-friend').forEach((btn) => {
            btn.addEventListener('click', () => {
                selectUser(
                    parseInt(btn.dataset.userId, 10),
                    btn.getAttribute('data-user-name') || '',
                    '',
                    'none',
                    null
                );
            });
        });

        resultsDiv.querySelectorAll('.js-anonymous-chat').forEach((btn) => {
            btn.addEventListener('click', () => {
                startAnonymousChatFromSearch(
                    btn.getAttribute('data-token') || '',
                    btn.getAttribute('data-user-name') || ''
                );
            });
        });
    }

    function renderAnonymousChatButton(user) {
        if (!user.can_anonymous_chat || !user.anonymous_chat_token) {
            return '';
        }

        const safeToken = encodeURIComponent(user.anonymous_chat_token);
        const safeName = (user.full_name || user.name || '').replace(/"/g, '&quot;');
        return `
            <button type="button"
                    class="js-anonymous-chat inline-flex items-center justify-center px-3 py-1.5 rounded-md text-xs font-medium bg-purple-600 text-white hover:bg-purple-700 w-full"
                    data-token="${safeToken}"
                    data-user-name="${safeName}"
                    title="Message ${safeName} without revealing your name">
                Anonymous Chat
            </button>
        `;
    }

    function startAnonymousChatFromSearch(token, userName) {
        if (!token) {
            showNotification('Unable to start anonymous chat.', 'error');
            return;
        }

        showLoading();

        fetch(anonymousChatStartUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
            },
            body: JSON.stringify({
                token: decodeURIComponent(token),
                know_peer: true,
            }),
        })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                if (!data.success) {
                    showNotification(data.error || 'Unable to start anonymous chat.', 'error');
                    return;
                }

                hideFriendSearchResults();
                document.getElementById('friend-search').value = '';
                window.location.href = data.redirect_url;
            })
            .catch(function () {
                hideLoading();
                showNotification('Unable to start anonymous chat.', 'error');
            });
    }

    // Clear search functionality
    document.getElementById('clear-search').addEventListener('click', function() {
        const searchInput = document.getElementById('friend-search');
        const resultsDiv = document.getElementById('search-results');
        const clearButton = document.getElementById('clear-search');

        searchInput.value = '';
        hideFriendSearchResults();
        clearButton.classList.add('hidden');
        filterFriendListCards('');
    });

    // Show/hide clear button based on input
    document.getElementById('friend-search').addEventListener('input', function(e) {
        const clearButton = document.getElementById('clear-search');
        if (e.target.value.length > 0) {
            clearButton.classList.remove('hidden');
        } else {
            clearButton.classList.add('hidden');
        }
    });

    // Search functionality (partial match + filter lists on this page)
    document.getElementById('friend-search').addEventListener('input', function(e) {
        const query = e.target.value;
        const resultsDiv = document.getElementById('search-results');

        clearTimeout(searchTimeout);
        filterFriendListCards(query);

        if (query.trim().length < 1) {
            hideFriendSearchResults();
            return;
        }

        searchTimeout = setTimeout(() => {
            resultsDiv.innerHTML = '<p class="text-sm text-gray-500 py-4 text-center">Loading…</p>';
            showFriendSearchResults();

            fetch(`${friendSearchUrl}?q=${encodeURIComponent(query.trim())}`, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            })
            .then(async (response) => {
                const data = await response.json().catch(() => null);
                if (!response.ok) {
                    throw new Error((data && data.message) ? data.message : 'Search request failed');
                }
                return Array.isArray(data) ? data : [];
            })
            .then(users => {
                renderSearchResults(users, resultsDiv);
                showFriendSearchResults();
            })
            .catch(error => {
                console.error('Search error:', error);
                resultsDiv.innerHTML = `
                    <div class="p-4 text-center">
                        <p class="text-red-500 text-sm">Error searching users</p>
                        <p class="text-gray-400 text-xs mt-1">Please try again</p>
                    </div>
                `;
                showFriendSearchResults();
            });
        }, 250);
    });

    function getStatusClass(status) {
        switch(status) {
            case 'accepted': return 'bg-green-100 text-green-800';
            case 'pending': return 'bg-yellow-100 text-yellow-800';
            case 'blocked': return 'bg-red-100 text-red-800';
            default: return 'bg-gray-100 text-gray-800';
        }
    }

    function getStatusText(status) {
        switch(status) {
            case 'accepted': return 'Friends';
            case 'pending': return 'Pending';
            case 'blocked': return 'Blocked';
            default: return 'Add Friend';
        }
    }

    function selectUser(userId, name, email, status, friendshipId) {
        if (status === 'none') {
            sendFriendRequest(userId, name);
        } else if (status === 'pending') {
            showNotification('Friend request already sent', 'warning');
        } else if (status === 'accepted') {
            // Navigate to chat with the friend
            window.location.href = '{{ url("/user-chat") }}?friend=' + userId;
        } else if (status === 'blocked') {
            showNotification('User is blocked', 'error');
        }
        hideFriendSearchResults();
        document.getElementById('friend-search').value = '';
    }

    function sendFriendRequest(userId, userName) {
        showLoading();

        fetch('{{ url("/friends/send-request") }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
            },
            body: JSON.stringify({ friend_id: userId })
        })
        .then(response => response.json())
        .then(data => {
            hideLoading();
            if (data.success) {
                showNotification(`Friend request sent to ${userName}!`, 'success');
                setTimeout(() => location.reload(), 1500);
            } else {
                showNotification(data.error || 'Error sending friend request', 'error');
            }
        })
        .catch(error => {
            hideLoading();
            console.error('Error:', error);
            showNotification('Error sending friend request', 'error');
        });
    }

    function acceptRequest(friendshipId) {
        showLoading();

            fetch(`{{ url('friends') }}/${friendshipId}/accept`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                }
            })
        .then(response => response.json())
        .then(data => {
            hideLoading();
            if (data.success) {
                showNotification('Friend request accepted!', 'success');
                setTimeout(() => location.reload(), 1500);
            } else {
                showNotification(data.error || 'Error accepting friend request', 'error');
            }
        })
        .catch(error => {
            hideLoading();
            console.error('Error:', error);
            showNotification('Error accepting friend request', 'error');
        });
    }

    function rejectRequest(friendshipId) {
        if (confirm('Are you sure you want to reject this friend request?')) {
            showLoading();

            fetch(`{{ url('friends') }}/${friendshipId}/reject`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                }
            })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                if (data.success) {
                    showNotification('Friend request rejected', 'info');
                    setTimeout(() => location.reload(), 1500);
                } else {
                    showNotification(data.error || 'Error rejecting friend request', 'error');
                }
            })
            .catch(error => {
                hideLoading();
                console.error('Error:', error);
                showNotification('Error rejecting friend request', 'error');
            });
        }
    }

    function cancelRequest(friendshipId) {
        if (confirm('Are you sure you want to cancel this friend request?')) {
            showLoading();

            fetch(`{{ url('friends') }}/${friendshipId}/cancel`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                }
            })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                if (data.success) {
                    showNotification('Friend request cancelled', 'info');
                    setTimeout(() => location.reload(), 1500);
                } else {
                    showNotification(data.error || 'Error cancelling friend request', 'error');
                }
            })
            .catch(error => {
                hideLoading();
                console.error('Error:', error);
                showNotification('Error cancelling friend request', 'error');
            });
        }
    }

    function removeFriend(friendshipId) {
        if (confirm('Are you sure you want to unfriend this user?')) {
            showLoading();

            fetch(`{{ url('friends') }}/${friendshipId}/remove`, {
                method: 'DELETE',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                }
            })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                if (data.success) {
                    showNotification('User unfriended successfully', 'info');
                    setTimeout(() => location.reload(), 1500);
                } else {
                    showNotification(data.error || 'Error unfriending user', 'error');
                }
            })
            .catch(error => {
                hideLoading();
                console.error('Error:', error);
                showNotification('Error unfriending user', 'error');
            });
        }
    }

    function showLoading() {
        document.getElementById('loading-overlay').classList.remove('hidden');
    }

    function hideLoading() {
        document.getElementById('loading-overlay').classList.add('hidden');
    }

    function showNotification(message, type = 'info') {
        // Create notification element
        const notification = document.createElement('div');
        notification.className = `fixed top-4 right-4 z-50 p-4 rounded-lg shadow-lg max-w-sm ${getNotificationClass(type)}`;
        notification.innerHTML = `
            <div class="flex items-center">
                <div class="flex-shrink-0">
                    ${getNotificationIcon(type)}
                </div>
                <div class="ml-3">
                    <p class="text-sm font-medium">${message}</p>
                </div>
                <div class="ml-auto pl-3">
                    <button onclick="this.parentElement.parentElement.remove()" class="text-white hover:text-gray-200">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>
            </div>
        `;

        document.body.appendChild(notification);

        // Auto remove after 5 seconds
        setTimeout(() => {
            if (notification.parentElement) {
                notification.remove();
            }
        }, 5000);
    }

    function getNotificationClass(type) {
        switch(type) {
            case 'success': return 'bg-green-500 text-white';
            case 'error': return 'bg-red-500 text-white';
            case 'warning': return 'bg-yellow-500 text-white';
            default: return 'bg-blue-500 text-white';
        }
    }

    function getNotificationIcon(type) {
        switch(type) {
            case 'success': return '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>';
            case 'error': return '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>';
            case 'warning': return '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.732 16.5c-.77.833.192 2.5 1.732 2.5z"></path></svg>';
            default: return '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>';
        }
    }

    // Hide search results when clicking outside
    document.addEventListener('click', function(e) {
        const searchResults = document.getElementById('search-results');
        const searchInput = document.getElementById('friend-search');
        const clearButton = document.getElementById('clear-search');
        if (!searchResults || !searchInput) {
            return;
        }
        if (
            !searchResults.contains(e.target)
            && !searchInput.contains(e.target)
            && !(clearButton && clearButton.contains(e.target))
        ) {
            hideFriendSearchResults();
        }
    });

    window.addEventListener('resize', placeFriendSearchResults);
    document.querySelector('.user-portal-main-flow')?.addEventListener('scroll', () => {
        if (!document.getElementById('search-results')?.classList.contains('hidden')) {
            placeFriendSearchResults();
        }
    }, { passive: true });
</script>

<x-story-ui :feed="$storyFeed" />
@endsection
