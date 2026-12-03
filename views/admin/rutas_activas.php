<?php
require_once __DIR__ . '/../../app/helpers/auth.php';
require_role('ADMIN');
require_once __DIR__ . '/../../config/db.php';

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

try {
    $tabla = $pdo->query("SHOW TABLES LIKE 'rutas_conductor'")->fetchColumn();
    if ($tabla === false) {
        echo json_encode(['ok' => true, 'rutas' => []], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $rutas = $pdo->query("
        SELECT r.id_ruta, r.id_usuario, u.nombre,
               r.origen_lat, r.origen_lng, r.destino_lat, r.destino_lng,
               r.distancia_km, r.duracion_min, r.estado, r.fecha_inicio
        FROM rutas_conductor r
        INNER JOIN usuarios u ON u.id_usuario = r.id_usuario
        INNER JOIN (
            SELECT id_usuario, MAX(id_ruta) AS id_ruta
            FROM rutas_conductor
            WHERE estado = 'EN_CURSO'
            GROUP BY id_usuario
        ) ult ON ult.id_ruta = r.id_ruta
        WHERE u.rol = 'CONDUCTOR'
        ORDER BY u.nombre
    ")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rutas as &$r) {
        $r['id_ruta'] = (int)$r['id_ruta'];
        $r['id_usuario'] = (int)$r['id_usuario'];
        foreach (['origen_lat', 'origen_lng', 'destino_lat', 'destino_lng'] as $campo) {
            $r[$campo] = (float)$r[$campo];
        }
        $r['distancia_km'] = $r['distancia_km'] === null ? null : (float)$r['distancia_km'];
        $r['duracion_min'] = $r['duracion_min'] === null ? null : (float)$r['duracion_min'];
    }
    unset($r);

    echo json_encode(['ok' => true, 'rutas' => $rutas], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('[VIGIA RUTAS] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'No se pudieron leer las rutas.'], JSON_UNESCAPED_UNICODE);
}
