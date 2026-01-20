<?php

namespace App\Controllers;

use App\Models\Transaction;
use App\Models\Category;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class TransactionController
{
    private EntityManager $em;

    public function __construct(EntityManager $em)
    {
        $this->em = $em;
    }

    public function index(Request $request, Response $response): Response
    {
        $params = $request->getQueryParams();
        $skip = isset($params['skip']) ? (int)$params['skip'] : 0;
        $limit = isset($params['limit']) ? (int)$params['limit'] : 100;

        $transactionRepo = $this->em->getRepository(Transaction::class);

        $qb = $transactionRepo->createQueryBuilder('t')
            ->distinct()
            ->leftJoin('t.category', 'c')
            ->addSelect('c')
            ->leftJoin('t.tags', 'tag')
            ->addSelect('tag')
            ->orderBy('t.id', 'ASC')
            ->setFirstResult($skip)
            ->setMaxResults($limit);

        // Avoid N+1 queries for relations while keeping pagination stable.
        $paginator = new Paginator($qb, true);
        $transactions = iterator_to_array($paginator->getIterator());

        $data = array_map(fn($t) => $t->toArray(), $transactions);

        $response->getBody()->write(json_encode($data, JSON_PRESERVE_ZERO_FRACTION));
        return $response->withHeader('Content-Type', 'application/json');
    }

    public function grid(Request $request, Response $response): Response
    {
        $params = $request->getQueryParams();
        $defaultPageSize = 10;
        $page = isset($params['page']) ? (int) $params['page'] : 1; // 1-indexed
        $size = isset($params['size']) ? (int) $params['size'] : $defaultPageSize;
        $sortBy = isset($params['sort_by']) ? (string) $params['sort_by'] : 'id';
        $sortOrder = isset($params['sort_order']) ? (string) $params['sort_order'] : 'asc';

        if ($page < 1) {
            $page = 1;
        }
        if ($size < 1) {
            $size = $defaultPageSize;
        }

        $sortOrderNormalized = strtolower($sortOrder) === 'desc' ? 'DESC' : 'ASC';

        // Whitelist sortable columns to avoid SQL injection.
        $sortable = [
            'id' => 't.id',
            'description' => 't.description',
            'amount' => 't.amount',
            'type' => 't.type',
            'category_id' => 't.category_id',
            'user_id' => 't.user_id',
            'date' => 't.date',
            'category' => 'c.name',
            'category_name' => 'c.name',
        ];
        $orderExpr = $sortable[$sortBy] ?? 't.id';

        $offset = ($page - 1) * $size;

        $conn = $this->em->getConnection();

        // Total transaction count (for pagination UI)
        $total = (int) $conn->fetchOne('SELECT COUNT(*) FROM transactions');

        // Raw SQL query with JOINs
        $sql = <<<SQL
            SELECT
                t.id,
                t.description,
                t.amount::float8 AS amount,
                t.type,
                t.category_id,
                t.user_id,
                to_char(t.date AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS"Z"') AS date,
                jsonb_build_object('id', c.id, 'name', c.name) AS category,
                COALESCE(
                    jsonb_agg(
                        DISTINCT jsonb_build_object('id', tag.id, 'name', tag.name)
                    ) FILTER (WHERE tag.id IS NOT NULL),
                    '[]'::jsonb
                ) AS tags
            FROM transactions t
            INNER JOIN categories c ON c.id = t.category_id
            LEFT JOIN transaction_tags tt ON tt.transaction_id = t.id
            LEFT JOIN tags tag ON tag.id = tt.tag_id
            GROUP BY
                t.id, t.description, t.amount, t.type, t.category_id, t.user_id, t.date,
                c.id, c.name
            ORDER BY {$orderExpr} {$sortOrderNormalized}
            LIMIT :limit OFFSET :offset
        SQL;

        $rows = $conn->fetchAllAssociative($sql, [
            'limit' => $size,
            'offset' => $offset,
        ]);

        $items = array_map(function (array $row): array {
            $category = $row['category'];
            if (is_string($category)) {
                $decoded = json_decode($category, true);
                $category = is_array($decoded) ? $decoded : null;
            }

            $tags = $row['tags'];
            if (is_string($tags)) {
                $decoded = json_decode($tags, true);
                $tags = is_array($decoded) ? $decoded : [];
            }

            return [
                'id' => (int) $row['id'],
                'description' => (string) $row['description'],
                'amount' => (float) $row['amount'],
                'type' => (string) $row['type'],
                'category_id' => (int) $row['category_id'],
                'user_id' => (int) $row['user_id'],
                'date' => (new \DateTime($row['date']))->format('Y-m-d\TH:i:s\Z'),
                'category' => $category,
                'tags' => $tags,
            ];
        }, $rows);

        $data = [
            'items' => $items,
            'total' => $total,
        ];

        $response->getBody()->write(json_encode($data, JSON_PRESERVE_ZERO_FRACTION));
        return $response->withHeader('Content-Type', 'application/json');
    }

    public function show(Request $request, Response $response, array $args): Response
    {
        $id = (int)$args['id'];

        $transactionRepo = $this->em->getRepository(Transaction::class);

        $transactions = $transactionRepo->createQueryBuilder('t')
            ->distinct()
            ->leftJoin('t.category', 'c')
            ->addSelect('c')
            ->leftJoin('t.tags', 'tag')
            ->addSelect('tag')
            ->where('t.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getResult();

        $transaction = $transactions[0] ?? null;

        if (!$transaction) {
            $error = ['detail' => 'Transaction not found'];
            $response->getBody()->write(json_encode($error));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
        }

        $response->getBody()->write(json_encode($transaction->toArray(), JSON_PRESERVE_ZERO_FRACTION));
        return $response->withHeader('Content-Type', 'application/json');
    }

    public function create(Request $request, Response $response): Response
    {
        $data = json_decode($request->getBody()->getContents(), true);

        if (
            empty($data['description']) ||
            !isset($data['amount']) ||
            empty($data['type']) ||
            !isset($data['category_id']) ||
            !isset($data['user_id'])
        ) {
            $error = ['detail' => 'Missing required fields'];
            $response->getBody()->write(json_encode($error));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(422);
        }

        $categoryRepo = $this->em->getRepository(Category::class);
        $category = $categoryRepo->find($data['category_id']);

        if (!$category) {
            $error = ['detail' => 'Category not found'];
            $response->getBody()->write(json_encode($error));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(422);
        }

        $transaction = new Transaction();
        $transaction->setDescription($data['description']);
        $transaction->setAmount((float)$data['amount']);
        $transaction->setType($data['type']);
        $transaction->setCategory($category);
        $transaction->setUserId((int)$data['user_id']);

        if (isset($data['date'])) {
            $transaction->setDate(new \DateTime($data['date']));
        }

        $this->em->persist($transaction);
        $this->em->flush();

        $response->getBody()->write(json_encode($transaction->toArray(), JSON_PRESERVE_ZERO_FRACTION));
        return $response->withHeader('Content-Type', 'application/json');
    }

    public function update(Request $request, Response $response, array $args): Response
    {
        $id = (int)$args['id'];
        $data = json_decode($request->getBody()->getContents(), true);

        $transactionRepo = $this->em->getRepository(Transaction::class);
        $transaction = $transactionRepo->find($id);

        if (!$transaction) {
            $error = ['detail' => 'Transaction not found'];
            $response->getBody()->write(json_encode($error));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
        }

        if (isset($data['description'])) {
            $transaction->setDescription($data['description']);
        }
        if (isset($data['amount'])) {
            $transaction->setAmount((float)$data['amount']);
        }
        if (isset($data['type'])) {
            $transaction->setType($data['type']);
        }
        if (isset($data['category_id'])) {
            $categoryRepo = $this->em->getRepository(Category::class);
            $category = $categoryRepo->find($data['category_id']);
            if ($category) {
                $transaction->setCategory($category);
            }
        }
        if (isset($data['user_id'])) {
            $transaction->setUserId((int)$data['user_id']);
        }

        $this->em->flush();

        $this->em->refresh($transaction);

        $response->getBody()->write(json_encode($transaction->toArray(), JSON_PRESERVE_ZERO_FRACTION));
        return $response->withHeader('Content-Type', 'application/json');
    }

    public function delete(Request $request, Response $response, array $args): Response
    {
        $id = (int)$args['id'];

        $transactionRepo = $this->em->getRepository(Transaction::class);

        $transactions = $transactionRepo->createQueryBuilder('t')
            ->distinct()
            ->leftJoin('t.category', 'c')
            ->addSelect('c')
            ->leftJoin('t.tags', 'tag')
            ->addSelect('tag')
            ->where('t.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getResult();

        $transaction = $transactions[0] ?? null;

        if (!$transaction) {
            $error = ['detail' => 'Transaction not found'];
            $response->getBody()->write(json_encode($error));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
        }

        $data = $transaction->toArray();

        $this->em->remove($transaction);
        $this->em->flush();

        $response->getBody()->write(json_encode($data, JSON_PRESERVE_ZERO_FRACTION));
        return $response->withHeader('Content-Type', 'application/json');
    }
}
