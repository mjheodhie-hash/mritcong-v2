<?php
return [
    // Absolute path to a trusted, maintained ImageMagick 7 executable; optional on Windows.
    'magick_binary'=>env('MRITCONG_MAGICK_BINARY',PHP_OS_FAMILY==='Linux'?'/usr/bin/magick':null),
];
