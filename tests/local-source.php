<?php

// A host may have an older mirrored package, including an optimized class map.
$source = dirname(__DIR__).'/src/';
foreach (glob($source.'{,Risk/}*.php', GLOB_BRACE) as $file) {
    $name = 'Chencongbao\\Tianai\\'.str_replace('/', '\\', substr($file, strlen($source), -4));
    $loader->addClassMap([$name => $file]);
}
