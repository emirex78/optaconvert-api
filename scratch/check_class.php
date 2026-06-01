<?php

require __DIR__.'/../vendor/autoload.php';

if (extension_loaded('gd')) {
    $info = gd_info();
    echo "GD version: " . $info['GD Version'] . "\n";
    echo "WebP Support: " . ($info['WebP Support'] ? 'Yes' : 'No') . "\n";
    echo "AVIF Support: " . (isset($info['AVIF Support']) && $info['AVIF Support'] ? 'Yes' : 'No') . "\n";
} else {
    echo "GD extension NOT loaded!\n";
}
