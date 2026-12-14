{{--
    User block pinned at the bottom of the user-portal sidebar.
    Account menu uses position:fixed so overflow on the rail does not clip it.

    $mobile = true  -> mobile drawer (always full width, closes the drawer on navigation)
    $mobile = false -> desktop sidebar (follows the collapsed rail state)
--}}
@php
    $sidebarProfileUser = auth()->user();
    $sidebarProfileMobile = (bool) ($mobile ?? false);
    $sidebarProfileActive = request()->is('profile', 'profile/*');
@endphp
<div class="user-sidebar-profile shrink-0 border-t border-gray-700 bg-gray-800 py-3 {{ $sidebarProfileMobile ? 'px-3' : '' }}"
     @unless($sidebarProfileMobile) :class="sidebarCollapsed ? 'px-2' : 'px-3'" @endunless>
    <div class="flex min-w-0 flex-nowrap items-center gap-1">
        <a href="{{ url('/profile') }}"
           title="{{ $sidebarProfileUser->name }}"
           @if($sidebarProfileMobile) @click="sidebarOpen = false" @endif
           class="flex min-w-0 flex-1 items-center overflow-hidden rounded-md p-1 transition-colors duration-200 hover:bg-gray-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 {{ $sidebarProfileActive ? 'bg-gray-700' : '' }}"
           @unless($sidebarProfileMobile) :class="sidebarCollapsed ? 'justify-center' : ''" @endunless>
            <img src="{{ $sidebarProfileUser->getProfilePictureUrl() }}"
                 alt="{{ $sidebarProfileUser->name }}"
                 class="h-10 w-10 shrink-0 rounded-full object-cover bg-indigo-100">
            <div class="ml-3 min-w-0 flex-1 overflow-hidden" @unless($sidebarProfileMobile) x-show="!sidebarCollapsed" @endunless>
                <p class="truncate text-sm font-medium text-white"><x-user-name :user="$sidebarProfileUser" :size="16" class="text-white" /></p>
                <p class="truncate text-xs text-gray-400">{{ $sidebarProfileUser->getRankText() }}</p>
            </div>
        </a>

        <div class="relative shrink-0 self-center"
             x-data="{
                open: false,
                menuStyle: '',
                toggle() {
                    this.open = !this.open;
                    if (this.open) {
                        this.$nextTick(() => this.place());
                    }
                },
                place() {
                    const btn = this.$refs.menuBtn;
                    const menu = this.$refs.menuPanel;
                    if (!btn || !menu) {
                        return;
                    }
                    const rect = btn.getBoundingClientRect();
                    const menuWidth = menu.offsetWidth || 192;
                    const menuHeight = menu.offsetHeight || 96;
                    let left = rect.right - menuWidth;
                    let top = rect.top - menuHeight - 8;
                    if (top < 8) {
                        top = rect.bottom + 8;
                    }
                    if (left < 8) {
                        left = 8;
                    }
                    if (left + menuWidth > window.innerWidth - 8) {
                        left = Math.max(8, window.innerWidth - menuWidth - 8);
                    }
                    this.menuStyle = 'position:fixed;top:' + top + 'px;left:' + left + 'px;z-index:200;';
                },
                close() {
                    this.open = false;
                }
             }"
             x-init="
                const scroller = $el.closest('.user-sidebar-scroll');
                if (scroller) {
                    scroller.addEventListener('scroll', () => { if (open) close(); }, { passive: true });
                }
             "
             @keydown.escape.window="close()"
             @resize.window="open && place()"
             @scroll.window="open && close()"
             @unless($sidebarProfileMobile) x-show="!sidebarCollapsed" @endunless>
            <button type="button"
                    x-ref="menuBtn"
                    @click="toggle()"
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md text-gray-400 transition-colors duration-200 hover:bg-gray-700 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400"
                    :aria-expanded="open.toString()"
                    aria-haspopup="true"
                    aria-label="Account menu">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v.01M12 12v.01M12 19v.01M12 6a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2z"></path>
                </svg>
            </button>
            <div x-show="open"
                 x-cloak
                 x-ref="menuPanel"
                 @click.away="close()"
                 x-transition:enter="transition ease-out duration-100"
                 x-transition:enter-start="opacity-0 scale-95"
                 x-transition:enter-end="opacity-100 scale-100"
                 x-transition:leave="transition ease-in duration-75"
                 x-transition:leave-start="opacity-100 scale-100"
                 x-transition:leave-end="opacity-0 scale-95"
                 :style="menuStyle"
                 class="w-48 origin-bottom-right rounded-md border border-gray-200 bg-white py-1 shadow-lg">
                <a href="{{ url('/profile/edit') }}"
                   @if($sidebarProfileMobile) @click="sidebarOpen = false" @endif
                   @click="close()"
                   class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                    </svg>
                    Edit Profile
                </a>
                <div class="border-t border-gray-100"></div>
                <form method="POST" action="{{ url('/logout') }}">
                    @csrf
                    <button type="submit"
                            class="flex w-full items-center text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
                        </svg>
                        Logout
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
