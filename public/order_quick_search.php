<?php
declare(strict_types=1);

define('PG_NO_HTML_REWRITE', true);

require __DIR__ . '/../app/bootstrap.php';

$user = require_tenant_user();
if (!can_manage_operations($user)) {
    http_response_code(403);
    header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
    echo json_encode(['groups' => []], JSON_UNESCAPED_UNICODE);
    exit;
}

$garageId = tenant_garage_id();
$q = clean_text(query_str('q'), 80);
header('Content-Type: application/json; charset=UTF-8');

if ($q === '') {
    echo json_encode(['groups' => []], JSON_UNESCAPED_UNICODE);
    exit;
}

$like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
$phoneDigits = '';
if (!preg_match('/\p{L}/u', $q)) {
    $digits = preg_replace('/\D+/', '', $q) ?? '';
    if (strlen($digits) >= 3) {
        $phoneDigits = $digits;
    }
}
$plateCompact = preg_replace('/[\s\-]+/u', '', $q) ?? '';

$customerParams = [$garageId, $like, $like];
$customerPhone = '';
if ($phoneDigits !== '') {
    $customerPhone = " OR REGEXP_REPLACE(c.phone, '[^0-9]', '') LIKE ?";
    $customerParams[] = '%' . $phoneDigits . '%';
}
$customerStmt = db()->prepare(
    "SELECT c.id, c.name, c.phone
     FROM customers c
     WHERE c.garage_id = ? AND (c.name LIKE ? OR c.phone LIKE ?{$customerPhone})
     ORDER BY c.name ASC, c.id ASC
     LIMIT 10"
);
$customerStmt->execute($customerParams);
$customerMatches = $customerStmt->fetchAll();

$vehicleClauses = [
    'v.plate_no LIKE ?',
    'v.plate_province LIKE ?',
    'v.make LIKE ?',
    'v.model LIKE ?',
    'c.name LIKE ?',
    'c.phone LIKE ?',
];
$vehicleParams = array_merge([$garageId], array_fill(0, 6, $like));
if ($plateCompact !== '') {
    $vehicleClauses[] = "REPLACE(REPLACE(CONCAT(v.plate_no, ' ', v.plate_province), ' ', ''), '-', '') LIKE ?";
    $vehicleParams[] = '%' . $plateCompact . '%';
}
if ($phoneDigits !== '') {
    $vehicleClauses[] = "REGEXP_REPLACE(c.phone, '[^0-9]', '') LIKE ?";
    $vehicleParams[] = '%' . $phoneDigits . '%';
}
$vehicleStmt = db()->prepare(
    'SELECT v.id, v.customer_id, v.plate_no, v.plate_province, v.make, v.model, v.year,
            c.name AS customer_name, c.phone AS customer_phone
     FROM vehicles v
     JOIN customers c ON c.id = v.customer_id AND c.garage_id = v.garage_id
     WHERE v.garage_id = ? AND (' . implode(' OR ', $vehicleClauses) . ')
     ORDER BY c.name ASC, v.plate_no ASC, v.id ASC
     LIMIT 80'
);
$vehicleStmt->execute($vehicleParams);
$vehicleMatches = $vehicleStmt->fetchAll();

$groups = [];
foreach ($customerMatches as $customer) {
    $cid = (int) $customer['id'];
    $groups[$cid] = [
        'customer' => [
            'id' => $cid,
            'name' => (string) $customer['name'],
            'phone' => (string) $customer['phone'],
        ],
        'vehicles' => [],
        'more' => false,
    ];
}
foreach ($vehicleMatches as $vehicle) {
    $cid = (int) $vehicle['customer_id'];
    if (!isset($groups[$cid])) {
        $groups[$cid] = [
            'customer' => [
                'id' => $cid,
                'name' => (string) $vehicle['customer_name'],
                'phone' => (string) $vehicle['customer_phone'],
            ],
            'vehicles' => [],
            'more' => false,
        ];
    }
    if (count($groups[$cid]['vehicles']) >= 20) {
        $groups[$cid]['more'] = true;
        continue;
    }
    $groups[$cid]['vehicles'][] = [
        'id' => (int) $vehicle['id'],
        'plate' => plate_text($vehicle),
        'name' => vehicle_name($vehicle),
        'label' => vehicle_label($vehicle),
    ];
}

$groups = array_slice(array_values($groups), 0, 10);
echo json_encode(['groups' => $groups], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
