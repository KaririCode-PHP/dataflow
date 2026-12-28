<?php

declare(strict_types=1);

namespace KaririCode\DataFlow\Core\Source;

/** Makes HttpSource see a PHP without ext-curl; load it only in a separate process. */
function function_exists(string $function): bool
{
    return $function !== 'curl_init' && \function_exists($function);
}
