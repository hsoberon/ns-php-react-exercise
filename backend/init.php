<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/config/doctrine.php';

use App\Models\Transaction;
use App\Models\Category;
use App\Models\Tag;

echo "Creating database tables..." . PHP_EOL;

$em = createEntityManager();
$schemaTool = new \Doctrine\ORM\Tools\SchemaTool($em);

$classes = [
    $em->getClassMetadata(Category::class),
    $em->getClassMetadata(Transaction::class),
    $em->getClassMetadata(Tag::class),
];

try {
    // Keep existing tables; add missing ones (incl. join tables) without dropping.
    $schemaTool->updateSchema($classes, true);
    echo "Schema is up to date." . PHP_EOL;
} catch (\Exception $e) {
    echo "Schema update error: " . $e->getMessage() . PHP_EOL;
}
