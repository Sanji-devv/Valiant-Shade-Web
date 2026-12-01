@switch($typeKey)
    @case('royal_news')
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M6 20h12M9 20V10l-2-2V6a3 3 0 0 1 6 0v2l-2 2v10"/><path d="M12 6V4"/><path d="M8 4h8"/></svg>
        @break
    @case('guild_news')
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l7 4v6c0 4.5-3.5 7.5-7 8-3.5-.5-7-3.5-7-8V7l7-4z"/></svg>
        @break
    @case('royal_rumor')
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M4 21V10l8-6 8 6v11"/><path d="M9 21v-6h6v6"/><path d="M9 10h6"/></svg>
        @break
    @case('guild_rumor')
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M8 21h8"/><path d="M12 17V9"/><path d="M7 9h10l-1-4H8L7 9z"/><path d="M6 9c0 2.5 1.5 4 3 5s3 2.5 3 5"/></svg>
        @break
    @case('environment_rumor')
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21c-4-3-7-6-7-10a7 7 0 0 1 14 0c0 4-3 7-7 10z"/><path d="M12 11v0"/></svg>
        @break
    @case('fallen_martyrs')
    @case('death_fallen')
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3a8 8 0 0 0-5.7 13.6L6 21l3.5-1.6a8 8 0 1 0 2.5-16.4z"/><path d="M9 10h.01M15 10h.01M9 15h6"/><path d="M12 13v2"/></svg>
        @break
    @case('death_memorial')
    @case('memorial_ceremony')
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3c-1.4 2-2 3.2-2 4.5a2 2 0 0 0 4 0C14 6.2 13.4 5 12 3z"/><path d="M8 10h8v11H8zM6 21h12"/></svg>
        @break
    @case('gossip_whispers')
    @case('gossip_scandal')
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5h16v12H9l-5 4z"/><path d="M8 10h.01M12 10h.01M16 10h.01"/></svg>
        @break
    @case('gossip_warning')
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 2.8 20h18.4L12 3z"/><path d="M12 9v5M12 17v.01"/></svg>
        @break
    @case('assassination_treason')
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="m5 4 15 15M4 9l5-5M15 20l5-5M19 4 4 19M20 9l-5-5M9 20l-5-5"/></svg>
        @break
    @case('expedition_reports')
    @case('expedition_victory')
    @case('expedition_call')
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M6 4.5A2.5 2.5 0 0 1 8.5 2H20v17H8.5A2.5 2.5 0 0 0 6 21.5z"/><path d="M6 4.5v17M10 7h6M10 11h6M10 15h4"/></svg>
        @break
    @case('guild_council')
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="m3 10 9-7 9 7M5 10v10h14V10M9 20v-6h6v6"/></svg>
        @break
    @case('treasury_funding')
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v5c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 11v5c0 1.7 3.6 3 8 3 1.5 0 2.9-.2 4-.5"/></svg>
        @break
    @case('mystery_prophecy')
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6-10-6-10-6z"/><circle cx="12" cy="12" r="3"/></svg>
        @break
    @default
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s6-5.2 6-10a6 6 0 1 0-12 0c0 4.8 6 10 6 10z"/><circle cx="12" cy="11" r="2"/></svg>
@endswitch
