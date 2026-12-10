<?php
/**
 * Root Login Redirector
 * Automatically routes direct /login.php requests to the primary client portal
 */

declare(strict_types=1);

header('Location: user/login.php', true, 302);
exit;
