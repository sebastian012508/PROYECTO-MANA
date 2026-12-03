<?php
require_once __DIR__ . '/../../app/helpers/auth.php';
require_role('ADMIN');
require_once __DIR__ . '/../../config/db.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

try {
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

    $stmt = $pdo->query("
        SELECT
            r.id_ruta,
            r.id_usuario,
            u.nombre,
            r.origen_lat,
            r.origen_lng,
            r.destino_lat,
            r.destino_lng,
            r.distancia_km,
            r.duracion_min,
            r.fecha_inicio
        FROM rutas_conductor r
        INNER JOIN usuarios u ON u.id_usuario = r.id_usuario
        WHERE r.estado = 'EN_CURSO'
        ORDER BY r.id_ruta DESC
    ");

    $rutas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'ok' => true,
        'rutas' => $rutas
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('[VIGIA ADMIN RUTAS] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'message' => 'No se pudieron cargar las rutas designadas.'
    ], JSON_UNESCAPED_UNICODE);
}