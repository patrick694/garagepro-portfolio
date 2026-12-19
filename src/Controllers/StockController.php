<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Database;
use GaragePro\Core\Response;
use GaragePro\Utils\SecurityHelper;
use GaragePro\Utils\Vin;
use GaragePro\Validators\StockValidator;

/**
 * StockController — voorraad/onderdelen.
 *
 * Onderdelen opzoeken op chassisnummer: GET /stock?vin=<deelstring>
 * en GET /stock/search?q=<tekst>&vin=<deelstring>. Eerlijke grens:
 * er is géén OEM-compatibiliteitscatalogus in GaragePro. De
 * VIN-context lost het voertuig op en zet onderdelen die eerder op
 * werkorders van dat voertuig gebruikt zijn bovenaan
 * (used_for_vin=true, used_for_vehicle_count); de rest blijft een
 * gewone voorraadzoekopdracht. vin_context zegt dat expliciet.
 */
class StockController extends ResourceController
{
    protected string $table = 'stock_items';
    protected string $entityName = 'Artikel';
    protected string $resourceName = 'stock';
    protected ?string $validatorClass = StockValidator::class;
    protected array $filterableColumns = ['category', 'supplier_id', 'is_active'];
    // Inkoopprijzen/marge niet voor monteur.
    protected array $sensitiveFields = [
        'unit_cost' => ['receptie', 'boekhouding'],
        'purchase_price' => ['receptie', 'boekhouding'],
    ];
    protected array $searchColumns = ['part_code', 'part_number', 'part_name', 'ean', 'category', 'location'];
    protected array $allowedColumns = [
        'part_code', 'part_number', 'part_name', 'ean', 'category', 'supplier_id',
        'unit_cost', 'purchase_price', 'sell_price', 'vat_percentage',
        'quantity', 'quantity_in_stock', 'minimum_quantity', 'minimum_stock',
        'reorder_quantity', 'location', 'is_active',
    ];

    public function index(): Response
    {
        $vin = $this->getRequest()->getQuery('vin');
        if (is_string($vin) && trim($vin) !== '') {
            $pagination = $this->getPaginationParams();
            $search = $this->getRequest()->getQuery('search');
            return $this->vinContextSearch(
                $vin,
                is_string($search) ? $search : null,
                $pagination['page'],
                $pagination['per_page']
            );
        }
        return parent::index();
    }

    public function search(): Response
    {
        $vin = $this->getRequest()->getQuery('vin');
        if (is_string($vin) && trim($vin) !== '') {
            $query = $this->getRequest()->getQuery('q', '');
            return $this->vinContextSearch(
                $vin,
                is_string($query) && trim($query) !== '' ? $query : null,
                1,
                100
            );
        }
        return parent::search();
    }

    /**
     * Voorraad in VIN-context. Responsvorm als index
     * (items/total/page/per_page/pages) plus vin_context.
     */
    private function vinContextSearch(
        string $vinQuery,
        ?string $search,
        int $page,
        int $perPage
    ): Response {
        try {
            $this->requirePermission($this->resourceName, 'index');
            $normalized = Vin::normalize($vinQuery) ?? '';
            if (strlen($normalized) < 4) {
                return $this->error(
                    'Validatie mislukt',
                    'VALIDATION_ERROR',
                    ['vin' => ['Geef minstens 4 tekens van het chassisnummer (VIN)']],
                    422
                );
            }
            if (
                strlen($normalized) === Vin::LENGTH
                && ($vinError = Vin::errorMessage($normalized)) !== null
            ) {
                return $this->error(
                    'Validatie mislukt',
                    'VALIDATION_ERROR',
                    ['vin' => [$vinError]],
                    422
                );
            }

            $like = '%' . SecurityHelper::escapeSqlLike($normalized) . '%';
            $vehicles = Database::fetchAll(
                'SELECT id, license_plate, vin, make, model, year
                 FROM vehicles
                 WHERE is_active = 1 AND UPPER(vin) LIKE ?
                 ORDER BY id ASC LIMIT 6',
                [$like]
            );

            if ($vehicles === []) {
                return $this->success([
                    'items' => [],
                    'total' => 0,
                    'page' => $page,
                    'per_page' => $perPage,
                    'pages' => 0,
                    'vin_context' => [
                        'vin_query' => $normalized,
                        'found' => false,
                        'ambiguous' => false,
                        'vehicle' => null,
                        'compatibility_source' => null,
                        'message' => 'Geen actief voertuig gevonden met dit chassisnummer;'
                            . ' er kan dus geen onderdelencontext bepaald worden.',
                    ],
                ]);
            }

            if (count($vehicles) > 1) {
                return $this->success([
                    'items' => [],
                    'total' => 0,
                    'page' => $page,
                    'per_page' => $perPage,
                    'pages' => 0,
                    'vin_context' => [
                        'vin_query' => $normalized,
                        'found' => true,
                        'ambiguous' => true,
                        'vehicle' => null,
                        'vehicles' => array_map(
                            static fn(array $row): array => Vin::decorate($row),
                            $vehicles
                        ),
                        'compatibility_source' => null,
                        'message' => 'Meerdere voertuigen matchen dit deel van het'
                            . ' chassisnummer; verfijn het VIN om onderdelen te zoeken.',
                    ],
                ]);
            }

            $vehicle = Vin::decorate($vehicles[0]);
            $where = ['s.is_active = 1'];
            $params = [(int) $vehicle['id']];
            if ($search !== null && trim($search) !== '') {
                $searchLike = '%' . SecurityHelper::escapeSqlLike(trim($search)) . '%';
                $columns = ['part_code', 'part_number', 'part_name', 'ean', 'category', 'location'];
                $where[] = '(' . implode(
                    ' OR ',
                    array_map(static fn(string $c): string => "s.{$c} LIKE ?", $columns)
                ) . ')';
                foreach ($columns as $_) {
                    $params[] = $searchLike;
                }
            }
            $whereSql = implode(' AND ', $where);
            $join = 'LEFT JOIN (
                        SELECT wl.stock_item_id, COUNT(*) AS used_count
                        FROM workorder_lines wl
                        JOIN workorders w ON w.id = wl.workorder_id
                        WHERE w.vehicle_id = ? AND wl.stock_item_id IS NOT NULL
                        GROUP BY wl.stock_item_id
                     ) u ON u.stock_item_id = s.id';

            $count = Database::fetchOne(
                "SELECT COUNT(*) AS total FROM stock_items s {$join} WHERE {$whereSql}",
                $params
            );
            $total = (int) ($count['total'] ?? 0);
            $offset = ($page - 1) * $perPage;
            $items = Database::fetchAll(
                "SELECT s.*,
                        COALESCE(u.used_count, 0) AS used_for_vehicle_count,
                        (u.stock_item_id IS NOT NULL) AS used_for_vin
                 FROM stock_items s {$join}
                 WHERE {$whereSql}
                 ORDER BY used_for_vin DESC, used_for_vehicle_count DESC, s.part_name ASC
                 LIMIT {$perPage} OFFSET {$offset}",
                $params
            );
            foreach ($items as &$item) {
                $item['used_for_vin'] = (bool) $item['used_for_vin'];
                $item['used_for_vehicle_count'] = (int) $item['used_for_vehicle_count'];
            }
            unset($item);

            return $this->success([
                'items' => $this->filterRowsForRole($items, $this->sensitiveFields),
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'pages' => $total > 0 ? (int) ceil($total / $perPage) : 0,
                'vin_context' => [
                    'vin_query' => $normalized,
                    'found' => true,
                    'ambiguous' => false,
                    'vehicle' => $vehicle,
                    'compatibility_source' => 'workorder_history',
                    'message' => 'Geen OEM-compatibiliteitscatalogus: onderdelen die eerder'
                        . ' op werkorders van dit voertuig gebruikt zijn staan bovenaan'
                        . ' (used_for_vin), de rest is gewone voorraad.',
                ],
            ]);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError('Artikel VIN-zoekopdracht error', $e);
        }
    }

    public function store(): Response
    {
        try {
            $this->requirePermission($this->resourceName, 'store');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->rejectUnknownFields($data)) {
                return $unknownError;
            }

            $validator = new StockValidator(true);
            if (!$validator->validate($data)) {
                return $this->error('Validatie mislukt', 'VALIDATION_ERROR', $validator->getErrors(), 422);
            }

            $id = $this->getRepo()->create($data);
            return $this->success(['id' => $id], 201);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError("{$this->entityName} store error", $e);
        }
    }

    public function update(): Response
    {
        try {
            $this->requirePermission($this->resourceName, 'update');
            $id = (int)$this->getRequest()->getParam('id');
            $data = $this->getRequest()->getJson();
            if ($unknownError = $this->rejectUnknownFields($data)) {
                return $unknownError;
            }

            $validator = new StockValidator(false);
            if (!$validator->validate($data)) {
                return $this->error('Validatie mislukt', 'VALIDATION_ERROR', $validator->getErrors(), 422);
            }

            if (!$this->getRepo()->findById($id)) {
                return $this->notFound("{$this->entityName} niet gevonden");
            }
            if ($data === []) {
                return $this->error('Geen velden om bij te werken', 'VALIDATION_ERROR', [], 422);
            }
            $this->getRepo()->updateRecord($id, $data);
            return $this->success(['id' => $id]);
        } catch (\GaragePro\Exceptions\AuthenticationException $e) {
            return $this->error($e->getMessage(), 'AUTH_ERROR', [], 401);
        } catch (\GaragePro\Exceptions\AuthorizationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->handleInternalError("{$this->entityName} update error", $e);
        }
    }
}
