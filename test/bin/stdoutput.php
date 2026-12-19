#!/usr/bin/env php
<?php

declare(strict_types=1);

while (true) {
    fwrite(STDOUT, "Output to STDOUT\n");
    fwrite(STDERR, "Output to STDERR\n");
}
