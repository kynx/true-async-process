<?php

declare(strict_types=1);

for ($i = 0; $i < 5; $i++) {
    fwrite(STDOUT, "$i stdout log " . str_repeat('a', $i) . "\n");
}
fwrite(STDERR, "Error output\n");
