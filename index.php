<?php
http_response_code(503);
header('Retry-After: 60');
header('Cache-Control: no-store');
echo 'Website update in progress';
