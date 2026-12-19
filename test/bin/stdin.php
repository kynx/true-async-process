#!/usr/bin/env php
<?php

declare(strict_types=1);

while (($message = fread(STDIN, 8096)) !== false) {
    match ($message) {
        "ERROR" => exit(1),
        "STOP"  => exit(0),
        default => fwrite(STDOUT, "$message\n"),
    };
}
