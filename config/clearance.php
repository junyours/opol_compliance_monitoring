<?php

return [
    'libreoffice_binary' => env(
        'CLEARANCE_LIBREOFFICE_PATH',
        PHP_OS_FAMILY === 'Windows'
            ? 'C:\\Program Files\\LibreOffice\\program\\soffice.com'
            : 'soffice'
    ),
];
