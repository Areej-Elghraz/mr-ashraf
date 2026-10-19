@switch($icon)
@case('leaf')<svg viewBox="0 0 24 24"><path d="M11 20A7 7 0 0 1 4 13c0-5 4-9 16-9 0 12-4 16-9 16z" /><path d="M4 21c2-6 6-9 12-11" /></svg>@break
@case('ruler')<svg viewBox="0 0 24 24"><rect x="2" y="9" width="20" height="6" rx="1" /><path d="M6 9v3M10 9v3M14 9v3M18 9v3" /></svg>@break
@case('drop')<svg viewBox="0 0 24 24"><path d="M12 3s6 6.5 6 11a6 6 0 0 1-12 0c0-4.5 6-11 6-11z" /></svg>@break
@case('shield')<svg viewBox="0 0 24 24"><path d="M12 3l7 3v5c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6z" /><path d="M9 12l2 2 4-4" /></svg>@break
@case('star')<svg viewBox="0 0 24 24"><path d="M12 3l2.2 5.8L20 11l-5.8 2.2L12 19l-2.2-5.8L4 11l5.8-2.2z" /></svg>@break
@endswitch
