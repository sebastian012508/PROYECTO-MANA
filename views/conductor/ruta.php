<?php
require_once __DIR__ . '/../../app/helpers/auth.php';
require_role('CONDUCTOR');
require_once __DIR__ . '/../../config/db.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function responderRuta(int $codigo, array $payload): void
{
    http_response_code($codigo);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

$idUsuario = (int)$_SESSION['id_usuario'];

try {
    // Asegura existencia de la tabla si aún no se corrió el SQL manual
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS rutas_conductor (
            id_ruta INT AUTO_INCREMENT PRIMARY KEY,
            id_usuario INT NOT NULL,
            origen_lat DECIMAL(10, 7) NOT NULL,
            origen_lng DECIMAL(10, 7) NOT NULL,
            destino_lat DECIMAL(10, 7) NOT NULL,
            destino_lng DECIMAL(10, 7) NOT NULL,
            distancia_km DECIMAL(8, 2) DEFAULT NULL,
            duracion_min DECIMAL(8, 2) DEFAULT NULL,
            estado ENUM('EN_CURSO', 'FINALIZADA') NOT NULL DEFAULT 'EN_CURSO',
            fecha_inicio DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            fecha_fin DATETIME DEFAULT NULL,
            INDEX idx_ruta_usuario_estado (id_usuario, estado),
            CONSTRAINT fk_ruta_usuario FOREIGN KEY (id_usuario)
                REFERENCES usuarios (id_usuario)
                ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->prepare("
            SELECT id_ruta, origen_lat, origen_lng, destino_lat, destino_lng, distancia_km, duracion_min, estado, fecha_inicio
            FROM rutas_conductor
            WHERE id_usuario = ? AND estado = 'EN_CURSO'
            ORDER BY id_ruta DESC LIMIT 1
        ");
        $stmt->execute([$idUsuario]);
        $ruta = $stmt->fetch(PDO::FETCH_ASSOC);
        responderRuta(200, ['ok' => true, 'ruta' => $ruta ?: null]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        responderRuta(405, ['ok' => false, 'message' => 'Método no permitido.']);
    }

    $datos = json_decode(file_get_contents('php://input'), true);
    if (!is_array($datos)) {
        responderRuta(400, ['ok' => false, 'message' => 'JSON inválido.']);
    }

    $accion = $datos['accion'] ?? 'iniciar';

    if ($accion === 'finalizar') {
        $stmt = $pdo->prepare("
            UPDATE rutas_conductor
            SET estado = 'FINALIZADA', fecha_fin = NOW()
            WHERE id_usuario = ? AND estado = 'EN_CURSO'
        ");
        $stmt->execute([$idUsuario]);
        responderRuta(200, ['ok' => true, 'message' => 'Recorrido finalizado.']);
    }

    // Acción: iniciar / designar ruta
    $oLat = $datos['origen_lat'] ?? null;
    $oLng = $datos['origen_lng'] ?? null;
    $dLat = $datos['destino_lat'] ?? null;
    $dLng = $datos['destino_lng'] ?? null;

    foreach ([$oLat, $oLng, $dLat, $dLng] as $coord) {
        if (!is_numeric($coord)) {
            responderRuta(400, ['ok' => false, 'message' => 'Coordenadas de origen o destino inválidas.']);
        }
    }

    $oLat = (float)$oLat;
    $oLng = (float)$oLng;
    $dLat = (float)$dLat;
    $dLng = (float)$dLng;

    if ($oLat < -90 || $oLat > 90 || $dLat < -90 || $dLat > 90 || $oLng < -180 || $oLng > 180 || $dLng < -180 || $dLng > 180) {
        responderRuta(400, ['ok' => false, 'message' => 'Coordenadas fuera de rango.']);
    }

    $distanciaKm = (isset($datos['distancia_km']) && is_numeric($datos['distancia_km'])) ? (float)$datos['distancia_km'] : null;
    $duracionMin = (isset($datos['duracion_min']) && is_numeric($datos['duracion_min'])) ? (float)$datos['duracion_min'] : null;

    // Cierra cualquier ruta anterior abierta del mismo conductor antes de crear la nueva
    $pdo->prepare("UPDATE rutas_conductor SET estado = 'FINALIZADA', fecha_fin = NOW() WHERE id_usuario = ? AND estado = 'EN_CURSO'")
        ->execute([$idUsuario]);

    $stmtIns = $pdo->prepare("
        INSERT INTO rutas_conductor
            (id_usuario, origen_lat, origen_lng, destino_lat, destino_lng, distancia_km, duracion_min, estado)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'EN_CURSO')
    ");
    $stmtIns->execute([$idUsuario, $oLat, $oLng, $dLat, $dLng, $distanciaKm, $duracionMin]);
    $idRuta = (int)$pdo->lastInsertId();

    responderRuta(200, [
        'ok' => true,
        'message' => 'Ruta designada y en curso.',
        'ruta' => [
            'id_ruta' => $idRuta,
            'origen_lat' => $oLat,
            'origen_lng' => $oLng,
            'destino_lat' => $dLat,
            'destino_lng' => $dLng,
            'distancia_km' => $distanciaKm,
            'duracion_min' => $duracionMin,
            'estado' => 'EN_CURSO'
        ]
    ]);
} catch (Throwable $e) {
    error_log('[VIGIA RUTA] ' . $e->getMessage());
    responderRuta(500, ['ok' => false, 'message' => 'Error interno al procesar la ruta.']);
}