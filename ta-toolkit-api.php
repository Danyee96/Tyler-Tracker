<?php
require __DIR__ . '/inc/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');

$user = current_user();
if (!$user || !personal_accounts_mode() || !ta_toolkit_has_access($user)) {
    http_response_code(403);
    echo json_encode(['ok'=>false, 'error'=>'TA Toolkit is restricted to the configured viewer.']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok(is_string($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null) ? $_SERVER['HTTP_X_CSRF_TOKEN'] : null)) {
    http_response_code(403);
    echo json_encode(['ok'=>false, 'error'=>'Invalid dashboard request.']);
    exit;
}
$config = ta_toolkit_config();
$token = $config['token'] ?? '';
$route = $_POST['r'] ?? '';
if (!is_string($route) || !preg_match('/^[a-z][a-z0-9_.]{0,79}$/D', $route) || !is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
    http_response_code(400);
    echo json_encode(['ok'=>false, 'error'=>'Invalid integration request.']);
    exit;
}
$params = $_POST;
unset($params['r'], $params['view']);
foreach ($params as $key => $value) {
    if (!is_string($value) || strlen($value) > 500 || !preg_match('/^[a-zA-Z0-9_]{1,60}$/D', $key)) {
        http_response_code(400);
        echo json_encode(['ok'=>false, 'error'=>'Invalid integration parameters.']);
        exit;
    }
}
session_write_close();
try {
    [$ok, $status, $result] = master_bridge_response(ta_toolkit_endpoint(), http_build_query(['r'=>'master.route','view'=>$route] + $params), 'X-TA-Bridge-Token', $token);
    if (!$ok || !is_array($result)) throw new RuntimeException('TA Toolkit did not return data.');
    http_response_code($status >= 200 && $status < 600 ? $status : 502);
    echo json_encode($result, JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $error) {
    http_response_code(502);
    echo json_encode(['ok'=>false, 'error'=>'The TA Toolkit connection is unavailable.']);
}
