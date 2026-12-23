<?php
/**
 * Certificates UI page has been removed from navigation and direct access.
 * Database tables and APIs are preserved without deletion.
 */
declare(strict_types=1);
http_response_code(403);
exit('403 Forbidden — Certificates page has been removed.');
