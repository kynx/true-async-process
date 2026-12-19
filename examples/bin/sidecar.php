<?php

declare(strict_types=1);

$timeout = (int) ($argv[1] ?? 10);
while ($timeout > 0) {
    echo "Sidecar crashing in $timeout seconds\n";
    sleep(1);
    $timeout--;
}
exit(1);
