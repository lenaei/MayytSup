<svg class="site-navigation-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
    @switch($name)
        @case('home')
            <path fill="currentColor" d="M2 11l10-8 10 8-1.7 2.1L19 12v8h-5v-5h-4v5H5v-8l-1.3 1.1z"/>
            @break
        @case('progress')
            <path fill="currentColor" d="M3 19h18v2H3zM4 12h3v5H4zM10 4h3v13h-3zM16 8h3v9h-3z"/>
            @break
        @case('pricing')
            <path fill="currentColor" fill-rule="evenodd" d="M3 3h9l9.5 9.5a1.4 1.4 0 010 2l-7 7a1.4 1.4 0 01-2 0L3 12V3zm5 3.2a1.8 1.8 0 100 3.6 1.8 1.8 0 000-3.6z"/>
            @break
        @case('terms')
            <path d="M12 22s8-3.6 8-10.5V6l-8-3-8 3v5.5C4 18.4 12 22 12 22z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
            <path d="M8.8 12.3l2.1 2.1 4.4-4.7" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
            @break
        @case('privacy')
            <path d="M7 10V7a5 5 0 0110 0v3m-5 5v2M6 10h12a2 2 0 012 2v7a2 2 0 01-2 2H6a2 2 0 01-2-2v-7a2 2 0 012-2z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
            @break
        @case('notices')
            <path d="M12 3v18m-5 0h10M4 6h16M5 6l-3 9a4 4 0 006 0L5 6zm14 0l-3 9a4 4 0 006 0l-3-9z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
            @break
    @endswitch
</svg>
