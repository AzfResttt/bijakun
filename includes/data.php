<?php
/**
 * Bijakun - helper ikon SVG + memuat konten belajar (content.php)
 */

function icon($name, $cls = '')
{
    static $i = [
        'home'    => '<path d="M3 11.5 12 4l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',
        'chat'    => '<path d="M4 4h16a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-8l-5 4v-4H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/>',
        'book'    => '<path d="M2 5c3-1.5 7-1.5 10 1 3-2.5 7-2.5 10-1v14c-3-1.5-7-1.5-10 1-3-2.5-7-2.5-10-1z"/>',
        'chart'   => '<path d="M4 20V11h4v9zm6 0V4h4v16zm6 0v-6h4v6z"/>',
        'list'    => '<path fill-rule="evenodd" d="M9 3h6l1 2h3a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1h3zM7 10h2v2H7zm4 0h6v2h-6zm-4 4h2v2H7zm4 0h6v2h-6z"/>',
        'gear'    => '<circle cx="12" cy="12" r="8.4" fill="none" stroke="currentColor" stroke-width="3" stroke-dasharray="2.6 2.6"/><path fill-rule="evenodd" d="M12 4.6a7.4 7.4 0 1 0 0 14.8 7.4 7.4 0 0 0 0-14.8zm0 4.6a2.8 2.8 0 1 1 0 5.6 2.8 2.8 0 0 1 0-5.6z"/>',
        'bell'    => '<path d="M12 2a6 6 0 0 0-6 6v4l-2 3v1h16v-1l-2-3V8a6 6 0 0 0-6-6zm-2 17a2 2 0 0 0 4 0z"/>',
        'user'    => '<circle cx="12" cy="8" r="4.2"/><path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7z"/>',
        'folder'  => '<path d="M3 6a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
        'search'  => '<path fill-rule="evenodd" d="M10.5 3a7.5 7.5 0 1 0 4.4 13.6l4.3 4.3 1.4-1.4-4.3-4.3A7.5 7.5 0 0 0 10.5 3zm0 2a5.5 5.5 0 1 1 0 11 5.5 5.5 0 0 1 0-11z"/>',
        'heart'   => '<path d="M12 21s-8-4.9-8-11a4.5 4.5 0 0 1 8-2.8A4.5 4.5 0 0 1 20 10c0 6.1-8 11-8 11z"/>',
        'comment' => '<path fill-rule="evenodd" d="M4 4h16a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-8l-5 4v-4H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zm0 2v9h5v2l3-2h8V6z"/>',
        'send'    => '<path d="M12 3 5 10l1.4 1.4L11 6.8V21h2V6.8l4.6 4.6L19 10z"/>',
        'back'    => '<path d="m15 4-8 8 8 8 1.6-1.6L10.2 12l6.4-6.4z"/>',
        'smile'   => '<path fill-rule="evenodd" d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm0 2a8 8 0 1 1 0 16 8 8 0 0 1 0-16zM8.5 9.5a1.3 1.3 0 1 0 0 2.6 1.3 1.3 0 0 0 0-2.6zm7 0a1.3 1.3 0 1 0 0 2.6 1.3 1.3 0 0 0 0-2.6zM7.5 14a5 5 0 0 0 9 0z"/>',
        'plus'    => '<path d="M11 4h2v7h7v2h-7v7h-2v-7H4v-2h7z"/>',
        'play'    => '<path d="M7 4v16l13-8z"/>',
        'dots'    => '<circle cx="12" cy="5" r="2.4"/><circle cx="12" cy="12" r="2.4"/><circle cx="12" cy="19" r="2.4"/>',
        'users'   => '<circle cx="12" cy="8" r="3.4"/><circle cx="5.5" cy="9.5" r="2.6"/><circle cx="18.5" cy="9.5" r="2.6"/><path d="M5.5 20c0-3.6 2.9-6.2 6.5-6.2s6.5 2.6 6.5 6.2zM1 19c0-2.6 1.8-4.6 4.4-4.9A7.8 7.8 0 0 0 3.6 19zm22 0c0-2.6-1.8-4.6-4.4-4.9a7.8 7.8 0 0 1 1.8 4.9z"/>',
        'leave'   => '<path d="M4 3h9a1 1 0 0 1 1 1v4h-2V5H5v14h7v-3h2v4a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1zm13.6 4.4L22.2 12l-4.6 4.6-1.4-1.4 2.2-2.2H9v-2h9.4l-2.2-2.2z"/>',
        'image'   => '<path fill-rule="evenodd" d="M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zm0 2v9.6l4.3-4.3a1 1 0 0 1 1.4 0l3.3 3.3 2.3-2.3a1 1 0 0 1 1.4 0L20 15.6V6zm11.5 1.5a2 2 0 1 1 0 4 2 2 0 0 1 0-4z"/>',
        'close'   => '<path d="m6.4 5 5.6 5.6L17.6 5 19 6.4 13.4 12l5.6 5.6-1.4 1.4-5.6-5.6L6.4 19 5 17.6 10.6 12 5 6.4z"/>',
        'pause'   => '<path d="M6 4h4v16H6zm8 0h4v16h-4z"/>',
        'shield'  => '<path fill-rule="evenodd" d="M12 2 4 5v6c0 5 3.4 9.4 8 11 4.6-1.6 8-6 8-11V5zm-1 13.4-3.7-3.7 1.4-1.4 2.3 2.3 4.3-4.3 1.4 1.4z"/>',
        'flag'    => '<path d="M5 2h2v1h11l-2 5 2 5H7v9H5z"/>',
        'lock'    =>'<path fill-rule="evenodd" d="M12 2a5 5 0 0 0-5 5v3H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2h-1V7a5 5 0 0 0-5-5zm-3 8V7a3 3 0 1 1 6 0v3zm3 3.5a1.8 1.8 0 0 0-1 3.3V19h2v-2.2a1.8 1.8 0 0 0-1-3.3z"/>',
        'exam'    => '<path d="M6 2h9l5 5v13a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zm8 1.5V8h4.5zM8 12v2h8v-2zm0 4v2h5v-2z"/>',
        'trophy'  =>'<path d="M7 3h10v4a5 5 0 0 1-4 4.9V15h3v2h1v3H7v-3h1v-2h3v-3.1A5 5 0 0 1 7 7zM3 4h3v2a3 3 0 0 0 1.5 2.6L7 10a5 5 0 0 1-4-5zm18 0h-3v2a3 3 0 0 1-1.5 2.6L17 10a5 5 0 0 0 4-5z"/>',
        'flame'   => '<path d="M12 2s5 4 5 9.5a5 5 0 0 1-10 0c0-1.5.6-2.7 1.4-3.6C8.6 9 9.5 9.7 10 10c0-3 .5-5.5 2-8zm0 12c-1.4 0-2.5 1-2.5 2.4A2.5 2.5 0 0 0 12 19a2.5 2.5 0 0 0 2.5-2.6C14.500 15 13.400 14 12 14z"/>',
        'star'    => '<path d="m12 2 3 6.5 7 .8-5.2 4.8 1.4 7L12 17.600 5.800 21.100l1.400-7L2 9.300l7-.8z"/>',
    ];
    return '<svg class="ic ' . $cls . '" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">' . ($i[$name] ?? '') . '</svg>';
}

// Materi, bank soal, paket ujian, dan paket langganan ada di content.php
require_once __DIR__ . '/content.php';
