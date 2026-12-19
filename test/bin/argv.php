#!/usr/bin/env php
<?php

declare(strict_types=1);

echo ((string) json_encode($argv, JSON_UNESCAPED_SLASHES)) . "\n";
