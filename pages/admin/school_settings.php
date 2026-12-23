<?php
/**
 * School Settings UI page has been removed per Step 4.
 * School details are read from `school_settings` with `config/school.php` fallback.
 */
declare(strict_types=1);
http_response_code(403);
exit('403 Forbidden — School Settings page has been removed. Configure config/school.php instead.');
