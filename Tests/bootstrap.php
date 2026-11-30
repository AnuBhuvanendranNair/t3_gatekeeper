<?php

declare(strict_types=1);

// Standalone checkout (composer install in the extension) or installed in a TYPO3 project (packages/t3_gatekeeper)
foreach ([__DIR__ . '/../vendor/autoload.php', __DIR__ . '/../../../vendor/autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        require $autoload;
        return;
    }
}
throw new RuntimeException('No vendor/autoload.php found. Run "composer install" first.');
