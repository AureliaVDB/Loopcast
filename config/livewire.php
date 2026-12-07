<?php

/*
| Only what differs from Livewire's defaults (the rest is merged in from the package).
|
| Video uploads in the staff panel: up to 100 MB, the PHP limit in DDEV (upload_max_filesize).
| Larger originals go through the video pipeline (Phase 2), not through the browser.
*/

return [

    'temporary_file_upload' => [
        'disk' => env('LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK'),
        'rules' => ['required', 'file', 'max:102400'],   // KB = 100 MB
        'directory' => null,
        'middleware' => null,
        'preview_mimes' => ['png', 'gif', 'bmp', 'svg', 'wav', 'mp4', 'mov', 'avi', 'wmv', 'mp3', 'm4a', 'jpg', 'jpeg', 'mpga', 'webp', 'wma'],
        'max_upload_time' => 15,
        'cleanup' => true,
    ],

];
