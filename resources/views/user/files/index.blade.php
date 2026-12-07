@extends('layouts.user')

@section('content')
<x-user-page-shell fluid class="space-y-4 sm:space-y-5">
    <x-user-page-header title="My Files" subtitle="View and manage your personal and shared files.">
        <x-slot:icon>
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z"/>
            </svg>
        </x-slot:icon>
        <x-slot:actions>
            <button type="button" onclick="document.getElementById('user-create-folder-modal').classList.remove('hidden')"
                    class="user-header-btn-secondary inline-flex min-h-[44px] w-full items-center justify-center gap-1.5 rounded-lg border border-white/30 bg-white/10 px-3 py-2 text-xs font-medium text-white hover:bg-white/20 touch-manipulation sm:w-auto sm:text-sm">
                <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                New folder
            </button>
            <button type="button" onclick="document.getElementById('user-upload-file-modal').classList.remove('hidden')"
                    class="user-header-btn-primary inline-flex min-h-[44px] w-full items-center justify-center gap-1.5 rounded-lg bg-white px-3 py-2.5 text-xs font-semibold text-indigo-700 shadow-sm hover:bg-indigo-50 touch-manipulation sm:w-auto sm:px-4 sm:text-sm">
                <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/></svg>
                Upload file
            </button>
        </x-slot:actions>
    </x-user-page-header>

    @include('partials.user-flash')

    @if(isset($breadcrumbs) && count($breadcrumbs) > 0)
        <nav class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-slate-600" aria-label="Folder path">
            <a href="{{ url('/files') }}" class="font-medium text-indigo-600 hover:text-indigo-800">Home</a>
            @foreach($breadcrumbs as $breadcrumb)
                <span class="text-slate-300" aria-hidden="true">/</span>
                <a href="{{ url('/files?folder_id=' . $breadcrumb->id) }}" class="font-medium text-indigo-600 hover:text-indigo-800">{{ $breadcrumb->name }}</a>
            @endforeach
        </nav>
    @endif

    <form method="GET" action="{{ url('/files') }}" class="rounded-xl border border-slate-200 bg-white p-3 sm:p-4 shadow-sm">
        @if(!empty($currentFolder))
            <input type="hidden" name="folder_id" value="{{ $currentFolder->id }}">
        @endif
        <div class="flex flex-col gap-2 sm:flex-row">
            <div class="relative flex-1">
                <span class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none text-slate-400">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </span>
                <input type="search" name="search" value="{{ $search ?? '' }}"
                       placeholder="Search folders, filenames, descriptions, and PDF text…"
                       class="block w-full min-h-[44px] rounded-lg border border-slate-300 pl-10 pr-3 text-base text-slate-900 placeholder-slate-400 focus:border-indigo-500 focus:ring-indigo-500 sm:h-10 sm:min-h-0 sm:text-sm" />
            </div>
            <div class="flex gap-2">
                <button type="submit" class="inline-flex min-h-[44px] flex-1 items-center justify-center rounded-lg bg-indigo-600 px-4 text-sm font-medium text-white hover:bg-indigo-700 touch-manipulation sm:h-10 sm:min-h-0 sm:flex-none">Search</button>
                @if(!empty($search))
                    <a href="{{ url('/files' . (!empty($currentFolder) ? '?folder_id=' . $currentFolder->id : '')) }}"
                       class="inline-flex min-h-[44px] flex-1 items-center justify-center rounded-lg bg-slate-100 px-4 text-sm font-medium text-slate-700 hover:bg-slate-200 touch-manipulation sm:h-10 sm:min-h-0 sm:flex-none">Clear</a>
                @endif
            </div>
        </div>
        @if(!empty($isSearch))
            <p class="mt-2 text-sm text-slate-500">
                Showing results for “{{ $search }}” across folders you can access, file names, and indexed PDF content.
            </p>
        @endif
    </form>

    <x-user-dashboard-section
        title="{{ !empty($isSearch) ? 'Search results' : 'Your files' }}"
        description="{{ !empty($isSearch) ? 'Matches from folder names, filenames, descriptions, and PDF text.' : 'Browse folders, upload, share, and download.' }}"
    >
        <div class="overflow-visible -mx-1 sm:-mx-0">
            @if($files->count() > 0)
                <div class="grid grid-cols-2 gap-2 p-1 sm:grid-cols-3 sm:gap-4 sm:p-2 md:grid-cols-4 lg:grid-cols-5">
                    @foreach($files as $item)
                        <div class="group relative bg-gray-50 rounded-lg border border-gray-200 hover:border-indigo-300 hover:shadow-md transition-all duration-200 p-3">
                            @if($item->isFolder())
                                <a href="{{ url('/files?folder_id=' . $item->id) }}" class="block text-center">
                                    <div class="flex justify-center mb-2">
                                        <svg class="w-12 h-12 text-yellow-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-4l-2-2H5a2 2 0 00-2 2z" />
                                        </svg>
                                    </div>
                                    <h3 class="text-sm font-medium text-gray-900 truncate" title="{{ $item->name }}">{{ $item->name }}</h3>
                                    <p class="text-xs text-gray-500 mt-1">Folder</p>
                                    @if(!empty($isSearch))
                                        <p class="text-xs text-gray-400 mt-0.5 truncate" title="{{ $item->folder->name ?? 'Home' }}">
                                            In: {{ $item->folder->name ?? 'Home' }}
                                        </p>
                                    @endif
                                </a>
                            @else
                                <div class="text-center">
                                    @php
                                        $isImage = $item->mime_type && str_starts_with($item->mime_type, 'image/');
                                        $isVideo = $item->mime_type && str_starts_with($item->mime_type, 'video/');
                                        $isAudio = $item->mime_type && str_starts_with($item->mime_type, 'audio/');
                                        $thumbnailUrl = null;

                                        if ($isImage) {
                                            $thumbnailUrl = url('/files/' . $item->id . '/view');
                                        }
                                    @endphp

                                    @php
                                        $userPreviewUrl = url('/files/' . $item->id . '/view');
                                        $userPreviewOnclick = "openUserPreviewModal('{$item->id}', '" . addslashes($item->name) . "', '" . addslashes($item->mime_type ?? '') . "', '{$userPreviewUrl}')";
                                    @endphp
                                    <div class="flex justify-center mb-2 h-20 overflow-hidden rounded bg-gray-100 cursor-pointer hover:bg-gray-200/80 transition-colors"
                                         onclick="{{ $userPreviewOnclick }}">
                                        @if($thumbnailUrl)
                                            <img src="{{ $thumbnailUrl }}" alt="{{ $item->name }}"
                                                 class="w-full h-full object-cover hover:opacity-90 transition-opacity">
                                        @else
                                            <div class="w-full h-full flex items-center justify-center">
                                                @if($isVideo)
                                                    <svg class="w-10 h-10 text-purple-500" fill="currentColor" viewBox="0 0 20 20">
                                                        <path d="M2 6a2 2 0 012-2h6a2 2 0 012 2v8a2 2 0 01-2 2H4a2 2 0 01-2-2V6zM14.553 7.106A1 1 0 0014 8v4a1 1 0 00.553.894l2 1A1 1 0 0018 13V7a1 1 0 00-1.447-.894l-2 1z" />
                                                    </svg>
                                                @elseif($isAudio)
                                                    <svg class="w-10 h-10 text-green-500" fill="currentColor" viewBox="0 0 20 20">
                                                        <path fill-rule="evenodd" d="M9.383 3.076A1 1 0 0110 4v12a1 1 0 01-1.707.707L4.586 13H2a1 1 0 01-1-1V8a1 1 0 011-1h2.586l3.707-3.707a1 1 0 011.09-.217zM14.657 2.929a1 1 0 011.414 0A9.972 9.972 0 0119 10a9.972 9.972 0 01-2.929 7.071 1 1 0 01-1.414-1.414A7.971 7.971 0 0017 10c0-2.21-.894-4.208-2.343-5.657a1 1 0 010-1.414zm-2.829 2.828a1 1 0 011.415 0A5.983 5.983 0 0115 10a5.984 5.984 0 01-1.757 4.243 1 1 0 01-1.415-1.415A3.984 3.984 0 0013 10a3.983 3.983 0 00-1.172-2.828 1 1 0 010-1.415z" clip-rule="evenodd" />
                                                    </svg>
                                                @elseif(str_starts_with($item->mime_type ?? '', 'application/pdf'))
                                                    <svg class="w-10 h-10 text-red-500" fill="currentColor" viewBox="0 0 20 20">
                                                        <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4z" clip-rule="evenodd" />
                                                    </svg>
                                                @elseif(in_array($item->display_type_label, ['Spreadsheet', 'CSV'], true))
                                                    <svg class="w-10 h-10 text-emerald-600" fill="currentColor" viewBox="0 0 20 20">
                                                        <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4zm2 6a1 1 0 011-1h6a1 1 0 110 2H7a1 1 0 01-1-1zm1 3a1 1 0 100 2h6a1 1 0 100-2H7z" clip-rule="evenodd" />
                                                    </svg>
                                                @elseif($item->display_type_label === 'Document')
                                                    <svg class="w-10 h-10 text-blue-600" fill="currentColor" viewBox="0 0 20 20">
                                                        <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4zm2 6a1 1 0 011-1h6a1 1 0 110 2H7a1 1 0 01-1-1zm1 3a1 1 0 100 2h6a1 1 0 100-2H7z" clip-rule="evenodd" />
                                                    </svg>
                                                @else
                                                    <svg class="w-10 h-10 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                                    </svg>
                                                @endif
                                            </div>
                                        @endif
                                    </div>

                                    <h3 class="text-sm font-medium text-gray-900 truncate" title="{{ $item->original_name ?: $item->name }}">{{ $item->name }}</h3>
                                    <p class="text-xs font-medium text-indigo-600 mt-1">{{ $item->display_type_label }}</p>
                                    <p class="text-xs text-gray-500 mt-0.5">{{ $item->formatted_size }}</p>
                                    @if(!empty($isSearch))
                                        <p class="text-xs text-gray-400 mt-0.5 truncate" title="{{ $item->folder->name ?? 'Home' }}">
                                            In: {{ $item->folder->name ?? 'Home' }}
                                        </p>
                                    @endif
                                </div>
                            @endif

                            <div class="absolute top-2 right-2 opacity-0 group-hover:opacity-100 transition-opacity">
                                <div class="relative" x-data="{ open: false }">
                                    <button @click="open = !open" class="p-1 rounded-md hover:bg-gray-200 text-gray-600">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v.01M12 12v.01M12 19v.01M12 6a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2z" />
                                        </svg>
                                    </button>
                                    <div x-show="open" @click.away="open = false" x-cloak
                                         class="absolute right-0 mt-2 w-44 bg-white rounded-md shadow-lg z-10 border border-gray-200">
                                        <div class="py-1">
                                            @if($item->isFile())
                                                <button onclick="openUserPreviewModal('{{ $item->id }}', '{{ addslashes($item->name) }}', '{{ $item->mime_type }}', '{{ url('/files/' . $item->id . '/view') }}')"
                                                        class="block w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">Preview</button>
                                                <a href="{{ url('/files/' . $item->id . '/download') }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">Download</a>
                                            @elseif($item->isFolder())
                                                <a href="{{ url('/files?folder_id=' . $item->id) }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">Open</a>
                                            @endif
                                            @php
                                                $userIsOwner = $item->uploaded_by === auth()->id();
                                                $userCanViewShared = $userIsOwner || $item->canUserView(auth()->id());
                                            @endphp
                                            @if($userCanViewShared)
                                                <button type="button" onclick="openUserShareModal({{ $item->id }}, '{{ $item->type }}', {{ $userIsOwner ? 'true' : 'false' }})"
                                                        class="block w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">{{ $userIsOwner ? 'Share' : 'View shared' }}</button>
                                            @endif
                                            @if($userIsOwner)
                                                <form action="{{ url('/files/' . $item->id) }}" method="POST" class="block" onsubmit="return confirm('Are you sure you want to delete this {{ $item->type }}?{{ $item->isFolder() ? ' This will delete all contents inside.' : '' }}');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="block w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-red-50">Delete</button>
                                                </form>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="px-4 py-3 border-t border-gray-200">
                    {{ $files->appends(request()->query())->links() }}
                </div>
            @else
                <div class="py-12 text-center">
                    <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-4l-2-2H5a2 2 0 00-2 2z" />
                    </svg>
                    <h3 class="mt-2 text-sm font-medium text-gray-900">
                        {{ !empty($isSearch) ? 'No matching files or folders' : 'No files or folders' }}
                    </h3>
                    <p class="mt-1 text-sm text-gray-500">
                        {{ !empty($isSearch) ? 'Try a different search term, or clear the search to browse folders.' : 'Start by uploading a file or creating a folder.' }}
                    </p>
                </div>
            @endif
        </div>
    </x-user-dashboard-section>

    <!-- Upload Modal -->
    <div id="user-upload-file-modal" class="user-portal-modal user-portal-modal--page hidden">
        <div class="user-portal-modal__backdrop" onclick="document.getElementById('user-upload-file-modal').classList.add('hidden')"></div>
        <div class="user-portal-modal__dialog user-portal-modal__dialog--wide">
            <div class="user-portal-modal__panel">
                <div class="user-portal-modal__header">
                    <div class="user-portal-modal__header-row">
                        <h3 class="user-portal-modal__title">Upload file</h3>
                        <button type="button" onclick="document.getElementById('user-upload-file-modal').classList.add('hidden')" class="user-portal-modal__close" aria-label="Close">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                </div>
                <div class="user-portal-modal__body">
                <!-- Upload Progress (Hidden by default) -->
                <div id="user-upload-progress-container" class="hidden mb-4">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-sm font-medium text-gray-700">Uploading...</span>
                        <span id="user-upload-percentage" class="text-sm font-medium text-indigo-600">0%</span>
                    </div>
                    <div class="w-full bg-gray-200 rounded-full h-2.5">
                        <div id="user-upload-progress-bar" class="bg-indigo-600 h-2.5 rounded-full transition-all duration-300 ease-out" style="width: 0%"></div>
                    </div>
                    <p id="user-upload-status" class="text-xs text-gray-500 mt-2">Preparing upload...</p>
                </div>

                <form id="user-upload-file-form" action="{{ url('/files') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="folder_id" value="{{ $currentFolder->id ?? null }}">
                    <div class="mb-4">
                        <label for="user-file" class="block text-sm font-medium text-gray-700 mb-2">Select File or Video (Max: 5GB)</label>
                        <input type="file" name="file" id="user-file" required accept="*/*"
                               class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-md file:border-0 file:text-sm file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100">
                        <p class="mt-1 text-xs text-gray-500">You can upload documents, images, and videos. Maximum file size: 5GB.</p>
                    </div>
                    <div class="mb-4">
                        <label for="user-description" class="block text-sm font-medium text-gray-700 mb-2">Description (Optional)</label>
                        <textarea name="description" id="user-description" rows="3"
                                  class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500"></textarea>
                    </div>
                </form>
                </div>
                <div id="user-upload-form-buttons" class="user-portal-modal__footer">
                    <button type="button" onclick="document.getElementById('user-upload-file-modal').classList.add('hidden')"
                            class="user-portal-modal__btn user-portal-modal__btn--secondary">Cancel</button>
                    <button type="submit" form="user-upload-file-form" id="user-upload-submit-btn"
                            class="user-portal-modal__btn user-portal-modal__btn--primary">Upload</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Create Folder Modal -->
    <div id="user-create-folder-modal" class="user-portal-modal user-portal-modal--page hidden">
        <div class="user-portal-modal__backdrop" onclick="document.getElementById('user-create-folder-modal').classList.add('hidden')"></div>
        <div class="user-portal-modal__dialog">
            <div class="user-portal-modal__panel">
                <div class="user-portal-modal__header">
                    <div class="user-portal-modal__header-row">
                        <h3 class="user-portal-modal__title">Create folder</h3>
                        <button type="button" onclick="document.getElementById('user-create-folder-modal').classList.add('hidden')" class="user-portal-modal__close" aria-label="Close">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                </div>
                <div class="user-portal-modal__body">
                <form id="user-create-folder-form" action="{{ url('/files/create-folder') }}" method="POST">
                    @csrf
                    <input type="hidden" name="folder_id" value="{{ $currentFolder->id ?? '' }}">
                    <div class="mb-4">
                        <label for="user-folder-name" class="block text-sm font-medium text-gray-700 mb-2">Folder Name</label>
                        <input type="text" name="name" id="user-folder-name" required
                               class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500">
                    </div>
                    <div class="mb-4">
                        <label for="user-folder-description" class="block text-sm font-medium text-gray-700 mb-2">Description (Optional)</label>
                        <textarea name="description" id="user-folder-description" rows="3"
                                  class="w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500"></textarea>
                    </div>
                </form>
                </div>
                <div class="user-portal-modal__footer">
                    <button type="button" onclick="document.getElementById('user-create-folder-modal').classList.add('hidden')"
                            class="user-portal-modal__btn user-portal-modal__btn--secondary">Cancel</button>
                    <button type="submit" form="user-create-folder-form"
                            class="user-portal-modal__btn user-portal-modal__btn--primary">Create</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Share Modal -->
    <div id="user-share-modal" class="user-portal-modal user-portal-modal--page hidden">
        <div class="user-portal-modal__backdrop" onclick="document.getElementById('user-share-modal').classList.add('hidden')"></div>
        <div class="user-portal-modal__dialog user-portal-modal__dialog--wide">
            <div class="user-portal-modal__panel">
                <div class="user-portal-modal__header">
                    <div class="user-portal-modal__header-row">
                        <h3 class="user-portal-modal__title">Share <span id="user-share-item-type"></span></h3>
                        <button type="button" onclick="document.getElementById('user-share-modal').classList.add('hidden')" class="user-portal-modal__close" aria-label="Close">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                            </svg>
                        </button>
                    </div>
                </div>
                <div class="user-portal-modal__body">
                <form id="user-share-form" method="POST" action="">
                    @csrf
                    <div id="user-public-share-section" class="mb-4">
                        <label class="flex items-start gap-2">
                            <input type="checkbox" id="user-share-is-public"
                                   class="mt-1 rounded border-gray-300 text-indigo-600 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50"
                                   onchange="toggleUserPublicShare()">
                            <span>
                                <span class="block text-sm font-medium text-gray-700">Public link (no login required)</span>
                                <span class="block text-xs text-gray-500">Anyone with the link can view this file or folder.</span>
                            </span>
                        </label>
                    </div>
                    <div class="mb-4">
                        <label for="user-share-link-input" class="block text-sm font-medium text-gray-700 mb-2">Share link</label>
                        <div class="flex gap-2">
                            <input type="text" id="user-share-link-input" readonly
                                   class="flex-1 min-w-0 px-3 py-2 border border-gray-300 rounded-md shadow-sm bg-gray-50 text-xs text-gray-700">
                            <button type="button" id="user-share-link-copy-btn" onclick="copyUserShareLink()" disabled
                                    class="shrink-0 px-3 py-2 border border-gray-300 rounded-md text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed">
                                Copy
                            </button>
                        </div>
                        <p id="user-share-link-help" class="mt-1 text-xs text-gray-500">Enable public link to share without login. Storage URL is not exposed.</p>
                    </div>
                    <div id="user-share-add-section" class="mb-4">
                        <div class="mb-4">
                            <label for="user-share-search-input" class="block text-sm font-medium text-gray-700 mb-2">Add user to folder (students &amp; employees)</label>
                            <div id="user-share-search-wrap" class="relative">
                                <input type="text" id="user-share-search-input" autocomplete="off" placeholder="Search by name or email..."
                                       class="w-full px-3 py-2 pr-9 border border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500">
                                <input type="hidden" name="user_id" id="user-share_user_id" value="">
                                <span class="absolute inset-y-0 right-0 flex items-center pr-2 pointer-events-none text-gray-400">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                                </span>
                                <ul id="user-share-search-results" class="hidden absolute z-10 mt-1 w-full max-h-48 overflow-auto rounded-md border border-gray-200 bg-white shadow-lg text-sm"></ul>
                            </div>
                            <p class="mt-1 text-xs text-gray-500">You can share this folder with other students and employees.</p>
                        </div>
                        <div class="mb-4 space-y-2">
                            <label class="flex items-center">
                                <input type="checkbox" name="can_view" value="1" checked
                                       class="rounded border-gray-300 text-indigo-600 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                <span class="ml-2 text-sm text-gray-700">Can view</span>
                            </label>
                            <label class="flex items-center" id="user-can-upload-container">
                                <input type="checkbox" name="can_upload" value="1"
                                       class="rounded border-gray-300 text-indigo-600 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                <span class="ml-2 text-sm text-gray-700">Can upload (folders only)</span>
                            </label>
                        </div>
                        <div class="flex justify-end">
                            <button type="submit" id="user-share-submit-btn"
                                    class="user-portal-modal__btn user-portal-modal__btn--primary">
                                Share
                            </button>
                        </div>
                    </div>
                </form>
                <div class="mt-4 border-t border-gray-200 pt-4">
                    <div class="flex items-center justify-between mb-2">
                        <h4 class="text-sm font-semibold text-gray-900">Shared with</h4>
                        <button type="button" class="text-xs text-indigo-600 hover:text-indigo-800 underline"
                                onclick="refreshUserSharedUsers()">
                            Refresh
                        </button>
                    </div>
                    <div id="user-shared-users-loading" class="text-sm text-gray-500">Loading...</div>
                    <div id="user-shared-users-empty" class="hidden text-sm text-gray-500">Not shared with anyone yet.</div>
                    <div id="user-shared-users-error" class="hidden text-sm text-red-600"></div>
                    <ul id="user-shared-users-list" class="hidden divide-y divide-gray-200 max-h-56 overflow-y-auto"></ul>
                </div>
                </div>
                <div class="user-portal-modal__footer">
                    <button type="button" onclick="document.getElementById('user-share-modal').classList.add('hidden')"
                            class="user-portal-modal__btn user-portal-modal__btn--secondary">
                        Close
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Preview Modal -->
    <div id="user-preview-modal" class="hidden fixed inset-0 bg-gray-900 bg-opacity-75 overflow-y-auto h-full w-full z-50">
        <div class="relative top-4 mx-auto p-5 border w-full max-w-4xl shadow-lg rounded-md bg-white mb-4">
            <div class="mt-3">
                <div class="flex items-center justify-between mb-4">
                    <h3 id="user-preview-file-name" class="text-lg font-medium text-gray-900"></h3>
                    <div class="flex items-center space-x-2">
                        <a id="user-preview-download-url" href="#" download
                           class="inline-flex items-center px-3 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50">
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                            </svg>
                            Download
                        </a>
                        <button onclick="document.getElementById('user-preview-modal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                </div>
                <div id="user-preview-content" class="bg-gray-50 rounded-lg p-4 min-h-[300px] flex items-center justify-center">
                    <!-- Content inserted via JS -->
                </div>
            </div>
        </div>
    </div>

    <!-- Fixed lower-left upload progress indicator (visible during upload) -->
    <div id="user-upload-floating-indicator" class="hidden fixed bottom-4 left-4 z-[9999] w-72 rounded-lg border border-gray-200 bg-white shadow-lg p-4">
        <div class="flex items-center gap-2 mb-2">
            <svg class="w-5 h-5 text-indigo-600 animate-pulse" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"></path>
            </svg>
            <span id="user-upload-floating-title" class="text-sm font-medium text-gray-900">Uploading...</span>
        </div>
        <div class="flex justify-between text-xs text-gray-600 mb-1">
            <span id="user-upload-floating-percent">0%</span>
            <span id="user-upload-floating-remaining">—</span>
        </div>
        <div class="w-full bg-gray-200 rounded-full h-2">
            <div id="user-upload-floating-bar" class="bg-indigo-600 h-2 rounded-full transition-all duration-300" style="width: 0%"></div>
        </div>
        <p id="user-upload-floating-detail" class="text-xs text-gray-500 mt-2 truncate">Preparing...</p>
    </div>

    @include('partials.file-storage-preview-script')

    <script>
        const USER_FILES_DOWNLOAD_URL = @json(url('/files/__FILE__/download'));
        const USER_FILES_VIEW_URL = @json(url('/files/__FILE__/view'));
        const USER_FILES_INDEX_URL = @json(url('/files'));
        const USER_FILES_PRESIGN_URL = @json(url('/files/presign'));
        const USER_FILES_CONFIRM_URL = @json(url('/files/confirm'));
        const USER_FILES_MULTIPART_INITIATE_URL = @json(url('/files/multipart/initiate'));
        const USER_FILES_MULTIPART_PRESIGN_CHUNK_URL = @json(url('/files/multipart/presign-chunk'));
        const USER_FILES_MULTIPART_UPLOAD_CHUNK_URL = @json(url('/files/multipart/upload-chunk'));
        const USER_FILES_MULTIPART_COMPLETE_URL = @json(url('/files/multipart/complete'));
        const USER_FILES_MULTIPART_ABORT_URL = @json(url('/files/multipart/abort'));
        const USER_FILES_SHARE_URL = @json(url('/files/__FILE__/share'));
        const USER_FILES_UNSHARE_URL = @json(url('/files/__FILE__/unshare'));
        const USER_FILES_SHARED_USERS_URL = @json(url('/files/__FILE__/shared-users'));
        const USER_FILES_SHARE_DETAILS_URL = @json(url('/files/__FILE__/share-details'));
        const USER_FILES_PUBLIC_SHARE_URL = @json(url('/files/__FILE__/public-share'));
        const USER_SHARE_USERS = @json($users ?? []);

        let currentUserShareItemId = null;
        let currentUserShareIsOwner = true;

        // Searchable user picker for share modal
        (function initUserShareSearch() {
            const searchInput = document.getElementById('user-share-search-input');
            const hiddenInput = document.getElementById('user-share_user_id');
            const resultsList = document.getElementById('user-share-search-results');
            if (!searchInput || !hiddenInput || !resultsList) return;

            function escapeHtml(s) {
                return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
            }
            function showResults(items) {
                resultsList.innerHTML = '';
                if (!items.length) {
                    resultsList.classList.remove('hidden');
                    const li = document.createElement('li');
                    li.className = 'px-3 py-2 text-gray-500';
                    li.textContent = 'No users match your search.';
                    resultsList.appendChild(li);
                    return;
                }
                items.forEach(u => {
                    const li = document.createElement('li');
                    li.className = 'px-3 py-2 cursor-pointer hover:bg-indigo-50 border-b border-gray-100 last:border-0';
                    li.dataset.userId = u.id;
                    li.dataset.userName = u.name || '';
                    li.dataset.userEmail = u.email || '';
                    li.innerHTML = '<span class="font-medium text-gray-900">' + escapeHtml(u.name) + '</span> <span class="text-gray-500">' + escapeHtml(u.email) + '</span> <span class="text-gray-400 text-xs">— ' + escapeHtml((u.role && u.role.charAt(0).toUpperCase() + u.role.slice(1)) || '') + '</span>';
                    li.addEventListener('click', function () {
                        hiddenInput.value = this.dataset.userId || '';
                        searchInput.value = (this.dataset.userName || '') + ' (' + (this.dataset.userEmail || '') + ')';
                        resultsList.classList.add('hidden');
                        searchInput.blur();
                    });
                    resultsList.appendChild(li);
                });
                resultsList.classList.remove('hidden');
            }
            function filterUsers(q) {
                const term = (q || '').toLowerCase().trim();
                if (!term) return USER_SHARE_USERS;
                return USER_SHARE_USERS.filter(u => {
                    const name = (u.name || '').toLowerCase();
                    const email = (u.email || '').toLowerCase();
                    const role = (u.role || '').toLowerCase();
                    return name.includes(term) || email.includes(term) || role.includes(term);
                });
            }

            searchInput.addEventListener('input', function () {
                hiddenInput.value = '';
                showResults(filterUsers(this.value));
            });
            searchInput.addEventListener('focus', function () {
                showResults(this.value ? filterUsers(this.value) : USER_SHARE_USERS);
            });
            searchInput.addEventListener('blur', function () {
                setTimeout(() => resultsList.classList.add('hidden'), 200);
            });
        })();

        document.getElementById('user-share-form')?.addEventListener('submit', function (e) {
            if (!currentUserShareIsOwner) {
                e.preventDefault();
                return;
            }
            if (!document.getElementById('user-share_user_id')?.value) {
                e.preventDefault();
                alert('Please search and select a user to add.');
            }
        });

        function setUserSharedUsersState(state) {
            const loading = document.getElementById('user-shared-users-loading');
            const empty = document.getElementById('user-shared-users-empty');
            const errEl = document.getElementById('user-shared-users-error');
            const list = document.getElementById('user-shared-users-list');
            loading.classList.add('hidden');
            empty.classList.add('hidden');
            errEl.classList.add('hidden');
            list.classList.add('hidden');
            if (state === 'loading') {
                loading.innerHTML = 'Loading…';
                loading.classList.remove('hidden');
            }
            if (state === 'empty') empty.classList.remove('hidden');
            if (state === 'error') errEl.classList.remove('hidden');
            if (state === 'list') list.classList.remove('hidden');
        }

        function renderUserSharedUsers(users) {
            const list = document.getElementById('user-shared-users-list');
            list.innerHTML = '';
            const isOwner = currentUserShareIsOwner;
            users.forEach(u => {
                const canView = !!(u.pivot && u.pivot.can_view);
                const canUpload = !!(u.pivot && u.pivot.can_upload);
                const name = String(u.name ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
                const email = String(u.email ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
                const removeBtn = isOwner ? '<button type="button" class="text-xs text-red-600 hover:text-red-800 underline user-unshare-btn" data-user-id="' + u.id + '">Remove</button>' : '';
                const li = document.createElement('li');
                li.className = 'py-2 flex items-center justify-between';
                li.innerHTML = `
                    <div class="min-w-0">
                        <div class="text-sm font-medium text-gray-900 truncate">${name}</div>
                        <div class="text-xs text-gray-500 truncate">${email}</div>
                        <div class="mt-1 flex flex-wrap gap-1">
                            ${canView ? '<span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] bg-green-100 text-green-800">View</span>' : ''}
                            ${canUpload ? '<span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] bg-indigo-100 text-indigo-800">Upload</span>' : ''}
                        </div>
                    </div>
                    <div class="flex-shrink-0 pl-2">${removeBtn}</div>
                `;
                list.appendChild(li);
            });
            list.querySelectorAll('.user-unshare-btn').forEach(btn => {
                btn.addEventListener('click', () => {
                    const userId = btn.getAttribute('data-user-id');
                    if (currentUserShareItemId && userId && confirm('Remove this user\'s access?')) {
                        unshareUserFromFile(currentUserShareItemId, userId);
                    }
                });
            });
        }

        function loadUserSharedUsers(fileId) {
            currentUserShareItemId = fileId;
            setUserSharedUsersState('loading');
            document.getElementById('user-shared-users-error').textContent = '';
            const url = USER_FILES_SHARED_USERS_URL.replace('__FILE__', fileId);
            fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(async (res) => {
                    const data = await res.json().catch(() => null);
                    if (!res.ok) throw new Error((data && data.message) ? data.message : 'Failed to load.');
                    return data;
                })
                .then(users => {
                    if (!Array.isArray(users) || users.length === 0) {
                        setUserSharedUsersState('empty');
                        return;
                    }
                    renderUserSharedUsers(users);
                    setUserSharedUsersState('list');
                })
                .catch(err => {
                    document.getElementById('user-shared-users-error').textContent = err && err.message ? err.message : 'Failed to load.';
                    setUserSharedUsersState('error');
                });
        }

        function refreshUserSharedUsers() {
            if (currentUserShareItemId) loadUserSharedUsers(currentUserShareItemId);
        }

        function unshareUserFromFile(fileId, userId) {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            fetch(USER_FILES_UNSHARE_URL.replace('__FILE__', fileId), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify({ user_id: userId }),
            })
            .then(res => res.json().catch(() => ({})))
            .then(() => loadUserSharedUsers(fileId))
            .catch(() => alert('Failed to remove sharing.'));
        }

        function copyUserShareLink() {
            const input = document.getElementById('user-share-link-input');
            if (!input || !input.value) {
                return;
            }

            navigator.clipboard.writeText(input.value)
                .then(() => alert('Link copied to clipboard.'))
                .catch(() => {
                    input.select();
                    document.execCommand('copy');
                    alert('Link copied to clipboard.');
                });
        }

        function applyUserShareLinkDetails(details, type, id) {
            const shareLinkInput = document.getElementById('user-share-link-input');
            const publicCheckbox = document.getElementById('user-share-is-public');
            const helpText = document.getElementById('user-share-link-help');
            const publicSection = document.getElementById('user-public-share-section');
            const copyBtn = document.getElementById('user-share-link-copy-btn');
            const isPublic = !!(details && details.is_public);

            if (publicSection) {
                publicSection.style.display = details && details.is_owner === false ? 'none' : 'block';
            }

            if (publicCheckbox) {
                publicCheckbox.checked = isPublic;
                publicCheckbox.disabled = !(details && details.is_owner);
            }

            if (shareLinkInput) {
                if (isPublic && details.public_url) {
                    shareLinkInput.value = details.public_url;
                    shareLinkInput.placeholder = '';
                } else {
                    shareLinkInput.value = '';
                    shareLinkInput.placeholder = 'Enable public link above to generate a shareable URL';
                }
            }

            if (copyBtn) {
                copyBtn.disabled = !(isPublic && details && details.public_url);
            }

            if (helpText) {
                helpText.textContent = isPublic
                    ? 'Anyone with this URL can view without logging in.'
                    : 'Turn on Public link to share without login. Private /files links always require sign-in.';
            }
        }

        function loadUserShareDetails(fileId, type) {
            const url = USER_FILES_SHARE_DETAILS_URL.replace('__FILE__', fileId);
            return fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(res => res.json())
                .then(details => {
                    applyUserShareLinkDetails(details, type, fileId);
                    return details;
                })
                .catch(() => applyUserShareLinkDetails(null, type, fileId));
        }

        function toggleUserPublicShare() {
            if (!currentUserShareItemId || !currentUserShareIsOwner) return;

            const checkbox = document.getElementById('user-share-is-public');
            const url = USER_FILES_PUBLIC_SHARE_URL.replace('__FILE__', currentUserShareItemId);

            fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
                body: new URLSearchParams({
                    _token: document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                    is_public: (checkbox && checkbox.checked) ? '1' : '0',
                }),
            })
                .then(res => res.json().then(data => ({ ok: res.ok, data })))
                .then(({ ok, data }) => {
                    if (!ok) throw new Error(data?.message || 'Failed to update public sharing.');
                    applyUserShareLinkDetails({
                        ...data,
                        is_owner: true,
                        requires_login_url: null,
                    }, document.getElementById('user-share-item-type').textContent.toLowerCase(), currentUserShareItemId);
                })
                .catch(err => {
                    alert(err?.message || 'Failed to update public sharing.');
                    loadUserShareDetails(currentUserShareItemId, document.getElementById('user-share-item-type').textContent.toLowerCase());
                });
        }

        function openUserShareModal(id, type, isOwner) {
            currentUserShareItemId = id;
            currentUserShareIsOwner = isOwner !== false;
            document.getElementById('user-share-item-type').textContent = type === 'folder' ? 'Folder' : 'File';
            document.getElementById('user-share-form').action = USER_FILES_SHARE_URL.replace('__FILE__', id);
            loadUserShareDetails(id, type);
            const addSection = document.getElementById('user-share-add-section');
            if (addSection) addSection.style.display = currentUserShareIsOwner ? 'block' : 'none';
            const canUploadContainer = document.getElementById('user-can-upload-container');
            if (canUploadContainer) canUploadContainer.style.display = type === 'folder' ? 'flex' : 'none';
            if (type !== 'folder') {
                const canUploadInput = document.querySelector('#user-share-form input[name="can_upload"]');
                if (canUploadInput) canUploadInput.checked = false;
            }
            document.getElementById('user-share_user_id').value = '';
            const searchInput = document.getElementById('user-share-search-input');
            if (searchInput) searchInput.value = '';
            const resultsList = document.getElementById('user-share-search-results');
            if (resultsList) resultsList.classList.add('hidden');
            const canViewInput = document.querySelector('#user-share-form input[name="can_view"]');
            if (canViewInput) canViewInput.checked = true;
            document.getElementById('user-share-modal').classList.remove('hidden');
            loadUserSharedUsers(id);
        }

        async function openUserPreviewModal(id, name, mimeType, url) {
            document.getElementById('user-preview-file-name').textContent = name;
            document.getElementById('user-preview-download-url').href = USER_FILES_DOWNLOAD_URL.replace('__FILE__', id);
            document.getElementById('user-preview-modal').classList.remove('hidden');

            await renderFileStoragePreview(document.getElementById('user-preview-content'), {
                name: name,
                mimeType: mimeType,
                url: url,
            });
        }

        // Direct upload to Spaces with progress
        document.addEventListener('DOMContentLoaded', function () {
            const form = document.getElementById('user-upload-file-form');
            if (!form) return;

            form.addEventListener('submit', function (e) {
                e.preventDefault();

                const formData = new FormData(form);
                const fileInput = document.getElementById('user-file');
                const file = fileInput?.files?.[0];

                if (!file) {
                    alert('Please select a file to upload.');
                    return;
                }

                const maxSize = 5368709120; // 5GB in bytes
                if (file.size > maxSize) {
                    alert('File size exceeds 5GB limit. Please select a smaller file.');
                    return;
                }

                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const folderId = formData.get('folder_id') || null;
                const description = formData.get('description') || '';

                // Show progress UI (modal + floating lower-left indicator)
                document.getElementById('user-upload-progress-container').classList.remove('hidden');
                document.getElementById('user-upload-form-buttons').style.display = 'none';
                document.getElementById('user-upload-status').textContent = 'Preparing upload for ' + file.name + '...';

                const totalBytes = file.size;
                const totalMB = (totalBytes / 1048576).toFixed(2);
                function showFloatingIndicator(show) {
                    const el = document.getElementById('user-upload-floating-indicator');
                    if (show) el.classList.remove('hidden'); else el.classList.add('hidden');
                }
                function updateFloatingIndicator(percent, uploadedBytes, totalBytes, detail) {
                    const el = document.getElementById('user-upload-floating-indicator');
                    el.classList.remove('hidden');
                    document.getElementById('user-upload-floating-percent').textContent = Math.round(percent) + '%';
                    document.getElementById('user-upload-floating-bar').style.width = percent + '%';
                    const upMB = (uploadedBytes / 1048576).toFixed(2);
                    const totMB = (totalBytes / 1048576).toFixed(2);
                    const remMB = ((totalBytes - uploadedBytes) / 1048576).toFixed(2);
                    document.getElementById('user-upload-floating-remaining').textContent = uploadedBytes >= totalBytes ? 'Done' : remMB + ' MB remaining';
                    document.getElementById('user-upload-floating-detail').textContent = detail || (upMB + ' MB of ' + totMB + ' MB');
                }

                showFloatingIndicator(true);
                document.getElementById('user-upload-floating-title').textContent = file.name.length > 28 ? file.name.slice(0, 25) + '...' : file.name;
                updateFloatingIndicator(0, 0, totalBytes, 'Preparing...');

                // Use chunked upload for videos or files larger than 10MB
                const CHUNK_SIZE = 10 * 1024 * 1024; // 10MB
                const isVideo = file.type && file.type.startsWith('video/');
                const useChunked = file.size > CHUNK_SIZE || isVideo;

                function hideFloatingIndicator() {
                    document.getElementById('user-upload-floating-indicator').classList.add('hidden');
                }
                function fallbackToDirectUpload() {
                    document.getElementById('user-upload-status').textContent = 'Uploading file...';
                    updateFloatingIndicator(0, 0, totalBytes, 'Uploading (no progress available)...');
                    fetch(form.action, {
                        method: 'POST',
                        body: formData,
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    })
                    .then(async (res) => {
                        if (res.ok) {
                            updateFloatingIndicator(100, totalBytes, totalBytes, 'Saved! Reloading...');
                            document.getElementById('user-upload-progress-bar').style.width = '100%';
                            document.getElementById('user-upload-percentage').textContent = '100%';
                            document.getElementById('user-upload-status').textContent = 'Saved! Reloading...';
                            setTimeout(() => window.location.reload(), 800);
                        } else {
                            const text = await res.text();
                            let msg = 'Upload failed.';
                            try {
                                const data = JSON.parse(text);
                                if (data && data.message) msg = data.message;
                            } catch (_) {
                                if (text) msg = text;
                            }
                            throw new Error(msg);
                        }
                    })
                    .catch((err) => {
                        hideFloatingIndicator();
                        document.getElementById('user-upload-status').textContent = 'Error: ' + (err?.message || 'Upload failed.');
                        document.getElementById('user-upload-progress-bar').classList.remove('bg-indigo-600');
                        document.getElementById('user-upload-progress-bar').classList.add('bg-red-600');
                        document.getElementById('user-upload-form-buttons').style.display = 'flex';
                    });
                }

                if (useChunked) {
                    // Chunked multipart upload
                    let uploadId = null;
                    let path = null;
                    let chunkSize = CHUNK_SIZE;
                    const totalChunks = Math.ceil(file.size / chunkSize);
                    const uploadedParts = [];

                    // Step 1: Initiate multipart upload
                    fetch(USER_FILES_MULTIPART_INITIATE_URL, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify({
                            original_name: file.name,
                            mime_type: file.type || null,
                            size: file.size,
                            folder_id: folderId,
                        }),
                    })
                    .then(async (res) => {
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok) {
                            const msg = (data.message || res.statusText || '').toLowerCase();
                            if (res.status === 500 || res.status === 503 || msg.includes('not configured') || msg.includes('spaces')) {
                                fallbackToDirectUpload();
                                return { _fallback: true };
                            }
                            throw new Error(data.message || 'Failed to initiate multipart upload.');
                        }
                        return data;
                    })
                    .then((initData) => {
                        if (initData && initData._fallback) return;
                        uploadId = initData.upload_id;
                        path = initData.path;
                        chunkSize = initData.chunk_size || CHUNK_SIZE;

                        // Step 2: Upload chunks sequentially
                        let currentChunk = 0;
                        const uploadChunk = (chunkIndex) => {
                            if (chunkIndex >= totalChunks) {
                                // All chunks uploaded, complete multipart upload
                                document.getElementById('user-upload-status').textContent = 'Completing upload...';
                                updateFloatingIndicator(99, file.size, file.size, 'Completing upload...');

                                fetch(USER_FILES_MULTIPART_COMPLETE_URL, {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'X-Requested-With': 'XMLHttpRequest',
                                        'X-CSRF-TOKEN': csrfToken,
                                    },
                                    body: JSON.stringify({
                                        upload_id: uploadId,
                                        path: path,
                                        parts: uploadedParts,
                                        original_name: file.name,
                                        mime_type: file.type || null,
                                        size: file.size,
                                        folder_id: folderId,
                                        description: description,
                                    }),
                                })
                                .then(async (res) => {
                                    const data = await res.json().catch(() => ({}));
                                    if (!res.ok) throw new Error(data.message || 'Failed to complete upload.');
                                    return data;
                                })
                                .then(() => {
                                    updateFloatingIndicator(100, file.size, file.size, 'Saved! Reloading...');
                                    document.getElementById('user-upload-progress-bar').style.width = '100%';
                                    document.getElementById('user-upload-percentage').textContent = '100%';
                                    document.getElementById('user-upload-status').textContent = 'Saved! Reloading...';
                                    setTimeout(() => window.location.reload(), 800);
                                })
                                .catch((err) => {
                                    hideFloatingIndicator();
                                    document.getElementById('user-upload-status').textContent = 'Error: ' + (err?.message || 'Failed to complete upload.');
                                    document.getElementById('user-upload-progress-bar').classList.remove('bg-indigo-600');
                                    document.getElementById('user-upload-progress-bar').classList.add('bg-red-600');
                                    document.getElementById('user-upload-form-buttons').style.display = 'flex';
                                });
                                return;
                            }

                            const start = chunkIndex * chunkSize;
                            const end = Math.min(start + chunkSize, file.size);
                            const chunk = file.slice(start, end);
                            const partNumber = chunkIndex + 1;

                            // Upload chunk via app server to avoid Spaces CORS
                            const fd = new FormData();
                            fd.append('upload_id', uploadId);
                            fd.append('path', path);
                            fd.append('part_number', String(partNumber));
                            fd.append('chunk', new File([chunk], file.name, { type: file.type || 'application/octet-stream' }));

                            fetch(USER_FILES_MULTIPART_UPLOAD_CHUNK_URL, {
                                method: 'POST',
                                headers: {
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'X-CSRF-TOKEN': csrfToken,
                                },
                                body: fd,
                            })
                            .then(async (res) => {
                                const data = await res.json().catch(() => ({}));
                                if (!res.ok) throw new Error(data.message || 'Chunk upload failed.');
                                return data;
                            })
                            .then((data) => {
                                uploadedParts.push({
                                    part_number: partNumber,
                                    etag: (data && data.etag) ? String(data.etag) : null,
                                });

                                        // Update progress (modal + floating indicator)
                                        const uploadedSoFar = Math.min((chunkIndex + 1) * chunkSize, file.size);
                                        const overallProgress = (uploadedSoFar / file.size) * 100;
                                        document.getElementById('user-upload-progress-bar').style.width = overallProgress + '%';
                                        document.getElementById('user-upload-percentage').textContent = Math.round(overallProgress) + '%';
                                        const uploadedMB = (uploadedSoFar / 1048576).toFixed(2);
                                        const totMB = (file.size / 1048576).toFixed(2);
                                        const remMB = ((file.size - uploadedSoFar) / 1048576).toFixed(2);
                                        document.getElementById('user-upload-status').textContent =
                                            `Chunk ${partNumber}/${totalChunks}: ${uploadedMB} MB / ${totMB} MB`;
                                        updateFloatingIndicator(overallProgress, uploadedSoFar, file.size,
                                            `${uploadedMB} MB of ${totMB} MB • ${remMB} MB remaining`);

                                // Upload next chunk
                                uploadChunk(chunkIndex + 1);
                            })
                            .catch((err) => {
                                hideFloatingIndicator();
                                document.getElementById('user-upload-status').textContent = 'Error: ' + (err?.message || 'Chunk upload failed.');
                                document.getElementById('user-upload-progress-bar').classList.remove('bg-indigo-600');
                                document.getElementById('user-upload-progress-bar').classList.add('bg-red-600');
                                document.getElementById('user-upload-form-buttons').style.display = 'flex';
                            });
                        };

                        // Start uploading chunks
                        uploadChunk(0);
                    })
                    .catch((err) => {
                        hideFloatingIndicator();
                        document.getElementById('user-upload-status').textContent = 'Error: ' + (err?.message || 'Failed to initiate upload.');
                        document.getElementById('user-upload-progress-bar').classList.remove('bg-indigo-600');
                        document.getElementById('user-upload-progress-bar').classList.add('bg-red-600');
                        document.getElementById('user-upload-form-buttons').style.display = 'flex';
                    });
                } else {
                    // Single PUT upload for smaller files (original method)
                    fetch(USER_FILES_PRESIGN_URL, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify({
                            original_name: file.name,
                            mime_type: file.type || null,
                            size: file.size,
                            folder_id: folderId,
                        }),
                    })
                    .then(async (res) => {
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok) {
                            const msg = (data.message || res.statusText || '').toLowerCase();
                            if (res.status === 500 || res.status === 503 || msg.includes('not configured') || msg.includes('spaces')) {
                                fallbackToDirectUpload();
                                return { _fallback: true };
                            }
                            throw new Error(data.message || 'Failed to prepare upload.');
                        }
                        return data;
                    })
                    .then((presign) => {
                        if (presign && presign._fallback) return;
                        const xhr = new XMLHttpRequest();

                        xhr.upload.addEventListener('progress', function (e) {
                            if (e.lengthComputable) {
                                const percent = (e.loaded / e.total) * 100;
                                const rounded = Math.round(percent);
                                document.getElementById('user-upload-progress-bar').style.width = percent + '%';
                                document.getElementById('user-upload-percentage').textContent = rounded + '%';
                                document.getElementById('user-upload-status').textContent = `Uploading to Spaces... (${rounded}%)`;
                                const upMB = (e.loaded / 1048576).toFixed(2);
                                const totMB = (e.total / 1048576).toFixed(2);
                                const remMB = ((e.total - e.loaded) / 1048576).toFixed(2);
                                updateFloatingIndicator(percent, e.loaded, e.total, upMB + ' MB of ' + totMB + ' MB • ' + remMB + ' MB remaining');
                            }
                        });

                        xhr.addEventListener('load', function () {
                            if (xhr.status >= 200 && xhr.status < 300) {
                                document.getElementById('user-upload-status').textContent = 'Upload complete! Saving record...';
                                updateFloatingIndicator(100, file.size, file.size, 'Saving record...');

                                fetch(USER_FILES_CONFIRM_URL, {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'X-Requested-With': 'XMLHttpRequest',
                                        'X-CSRF-TOKEN': csrfToken,
                                    },
                                    body: JSON.stringify({
                                        path: presign.path,
                                        original_name: file.name,
                                        mime_type: file.type || null,
                                        size: file.size,
                                        folder_id: folderId,
                                        description: description,
                                    }),
                                })
                                .then(async (res) => {
                                    const data = await res.json().catch(() => ({}));
                                    if (!res.ok) throw new Error(data.message || 'Failed to save uploaded file.');
                                    return data;
                                })
                                .then(() => {
                                    updateFloatingIndicator(100, file.size, file.size, 'Saved! Reloading...');
                                    document.getElementById('user-upload-progress-bar').style.width = '100%';
                                    document.getElementById('user-upload-percentage').textContent = '100%';
                                    document.getElementById('user-upload-status').textContent = 'Saved! Reloading...';
                                    setTimeout(() => window.location.reload(), 800);
                                })
                                .catch((err) => {
                                    hideFloatingIndicator();
                                    document.getElementById('user-upload-status').textContent = 'Error: ' + (err?.message || 'Failed to save file.');
                                    document.getElementById('user-upload-progress-bar').classList.remove('bg-indigo-600');
                                    document.getElementById('user-upload-progress-bar').classList.add('bg-red-600');
                                    document.getElementById('user-upload-form-buttons').style.display = 'flex';
                                });
                            } else {
                                hideFloatingIndicator();
                                var statusMsg = xhr.status ? ('HTTP ' + xhr.status) : 'request blocked or failed';
                                var body = '';
                                try { body = (xhr.responseText || '').trim(); } catch (e) { body = ''; }
                                if (body && body.length > 300) body = body.slice(0, 300) + '...';
                                document.getElementById('user-upload-status').textContent =
                                    'Error: Upload to Spaces failed (' + statusMsg + '). ' + (body ? ('Response: ' + body) : 'Check CORS/credentials/permissions.');
                                document.getElementById('user-upload-progress-bar').classList.remove('bg-indigo-600');
                                document.getElementById('user-upload-progress-bar').classList.add('bg-red-600');
                                document.getElementById('user-upload-form-buttons').style.display = 'flex';
                            }
                        });

                        xhr.addEventListener('error', function () {
                            hideFloatingIndicator();
                            try { console.error('Spaces upload XHR error', xhr); } catch (e) {}
                            // If direct browser PUT is blocked by CORS, fall back to server-side upload (no CORS).
                            document.getElementById('user-upload-status').textContent =
                                'Direct upload to Spaces was blocked (often CORS). Falling back to server upload...';
                            fallbackToDirectUpload();
                        });

                        xhr.open('PUT', presign.upload_url);
                        xhr.setRequestHeader('Content-Type', file.type || 'application/octet-stream');
                        if (presign.headers) {
                            Object.keys(presign.headers).forEach((key) => {
                                const lower = String(key).toLowerCase();
                                if (lower === 'host' || lower === 'content-length') return;
                                if (lower === 'content-type') return;
                                try { xhr.setRequestHeader(key, presign.headers[key]); } catch (e) {}
                            });
                        }
                        xhr.send(file);
                    })
                    .catch((err) => {
                        document.getElementById('user-upload-status').textContent = 'Error: ' + (err?.message || 'Upload failed.');
                        document.getElementById('user-upload-progress-bar').classList.remove('bg-indigo-600');
                        document.getElementById('user-upload-progress-bar').classList.add('bg-red-600');
                        document.getElementById('user-upload-form-buttons').style.display = 'flex';
                    });
                }
            });
        });
    </script>
</x-user-page-shell>
@endsection


