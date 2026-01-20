<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/config/doctrine.php';

use App\Models\Transaction;
use App\Models\Category;
use App\Models\Tag;

echo "Clearing existing data..." . PHP_EOL;

$em = createEntityManager();
$schemaTool = new \Doctrine\ORM\Tools\SchemaTool($em);
$classes = [
    $em->getClassMetadata(Category::class),
    $em->getClassMetadata(Transaction::class),
    $em->getClassMetadata(Tag::class),
];

// Ensure join tables (e.g. transaction_tags) exist before TRUNCATE.
try {
    $schemaTool->updateSchema($classes, true);
} catch (\Throwable $e) {
    // If schema update fails, we'll still attempt to truncate what exists.
}

$conn = $em->getConnection();

try {
    $conn->executeStatement("TRUNCATE TABLE transaction_tags, transactions, categories, tags RESTART IDENTITY CASCADE");
} catch (\Throwable $e) {
    // Backwards-compatible for environments without tags yet.
    $conn->executeStatement("TRUNCATE TABLE transactions, categories, tags RESTART IDENTITY CASCADE");
}

echo "Loading seed data from centralized JSON files..." . PHP_EOL;

$seedDataPath = __DIR__ . '/../data';
$categoriesData = json_decode(file_get_contents($seedDataPath . '/categories.json'), true);
$tagsData = json_decode(file_get_contents($seedDataPath . '/tags.json'), true);
$transactionsData = json_decode(file_get_contents($seedDataPath . '/transactions.json'), true);

echo "Seeding database with initial data..." . PHP_EOL;

$categories = [];

foreach ($categoriesData as $catName) {
    $category = new Category();
    $category->setName($catName);
    $em->persist($category);
    $categories[$catName] = $category;
}

$em->flush();

$tagEntities = [];

foreach ($tagsData as $tagName) {
    $tag = new Tag();
    $tag->setName($tagName);
    $em->persist($tag);
    $tagEntities[$tagName] = $tag;
}

$em->flush();

foreach ($transactionsData as $data) {
    $transactionTags = [];
    foreach ($data['tags'] as $tagName) {
        $transactionTags[] = $tagEntities[$tagName];
    }
    $transaction = new Transaction();
    $transaction->setDescription($data['description']);
    $transaction->setAmount($data['amount']);
    $transaction->setType($data['type']);
    $transaction->setCategory($categories[$data['category']]);
    $transaction->setTags($transactionTags);
    $transaction->setUserId($data['user_id']);
    $transaction->setDate(new DateTime($data['date']));
    $em->persist($transaction);
}

$em->flush();

echo "Database seeded successfully." . PHP_EOL;
echo "Seeded " . count($categoriesData) . " categories and " . count($transactionsData) . " transactions" . PHP_EOL;
