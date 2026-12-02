<?php
class AdminModel
{
    public function __construct(private PDO $db) {}

    public function resumen(): array
    {
        return [
            'conductores' => (int)$this->db->query("SELECT COUNT(*) FROM usuarios WHERE rol = 'CONDUCTOR'")->fetchColumn(),
            'sesiones' => (int)$this->db->query('SELECT COUNT(*) FROM sesiones')->fetchColumn(),
            'alertas' => (int)$this->db->query('SELECT COUNT(*) FROM alertas')->fetchColumn(),
        ];
    }

    public function sesionesRecientes(int $limite = 20): array
    {
        $limite = max(1, min($limite, 100));
        $sql = 'SELECT s.id_sesion, u.nombre, s.fecha_inicio, s.fecha_fin,
                       s.duracion_segundos, s.cantidad_alertas, s.estado
                FROM sesiones s
                INNER JOIN usuarios u ON u.id_usuario = s.id_usuario
                ORDER BY s.fecha_inicio DESC LIMIT ' . $limite;
        return $this->db->query($sql)->fetchAll();
    }

    public function conductores(): array
    {
        return $this->db->query(
            "SELECT u.id_usuario, u.nombre, u.nombres, u.apellido_paterno, u.apellido_materno,
                    u.usuario, u.correo, u.celular, u.id_departamento, d.nombre AS departamento,
                    u.direccion, u.tipo_licencia, u.activo, u.fecha_creacion
             FROM usuarios u
             LEFT JOIN departamentos d ON d.id_departamento = u.id_departamento
             WHERE u.rol = 'CONDUCTOR'
             ORDER BY u.apellido_paterno, u.nombres"
        )->fetchAll();
    }

    public function departamentos(): array
    {
        return $this->db->query(
            'SELECT id_departamento, nombre FROM departamentos ORDER BY id_departamento'
        )->fetchAll();
    }

    public function nombresDeUsuario(): array
    {
        return $this->db->query('SELECT usuario FROM usuarios')->fetchAll(PDO::FETCH_COLUMN);
    }

    public function insertarConductor(
        array $persona,
        string $usuario,
        ?string $tipoLicencia,
        string $password
    ): void {
        $st = $this->db->prepare(
            "INSERT INTO usuarios
                (nombres, apellido_paterno, apellido_materno, usuario, correo, celular,
                 id_departamento, direccion, tipo_licencia, password_hash, rol)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'CONDUCTOR')"
        );
        $st->execute([
            $persona['nombres'],
            $persona['apellido_paterno'],
            $persona['apellido_materno'],
            $usuario,
            $persona['correo'],
            $persona['celular'],
            $persona['id_departamento'],
            $persona['direccion'],
            $tipoLicencia,
            password_hash($password, PASSWORD_DEFAULT),
        ]);
    }

    public function actualizarConductor(
        int $idUsuario,
        array $persona,
        string $usuario,
        ?string $tipoLicencia,
        int $activo,
        ?string $nuevaPassword = null
    ): bool {
        $campos = 'nombres = ?, apellido_paterno = ?, apellido_materno = ?, usuario = ?, correo = ?,
                   celular = ?, id_departamento = ?, direccion = ?, tipo_licencia = ?, activo = ?';
        $valores = [
            $persona['nombres'],
            $persona['apellido_paterno'],
            $persona['apellido_materno'],
            $usuario,
            $persona['correo'],
            $persona['celular'],
            $persona['id_departamento'],
            $persona['direccion'],
            $tipoLicencia,
            $activo,
        ];

        if ($nuevaPassword !== null && $nuevaPassword !== '') {
            $campos .= ', password_hash = ?';
            $valores[] = password_hash($nuevaPassword, PASSWORD_DEFAULT);
        }

        $valores[] = $idUsuario;
        $st = $this->db->prepare("UPDATE usuarios SET $campos WHERE id_usuario = ? AND rol = 'CONDUCTOR'");
        return $st->execute($valores);
    }

    public function cambiarEstadoUsuario(int $idUsuario, int $activo): ?array
    {
        $stSelect = $this->db->prepare("SELECT usuario, correo FROM usuarios WHERE id_usuario = ? AND rol = 'CONDUCTOR' LIMIT 1");
        $stSelect->execute([$idUsuario]);
        $user = $stSelect->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            return null;
        }

        $stUpdate = $this->db->prepare("UPDATE usuarios SET activo = ? WHERE id_usuario = ? AND rol = 'CONDUCTOR'");
        $stUpdate->execute([$activo, $idUsuario]);

        return $user;
    }

    public function eliminarConductorConPassword(int $idUsuario, string $passwordCuenta): array
    {
        $stSelect = $this->db->prepare(
            "SELECT id_usuario, nombre, usuario, correo, password_hash
             FROM usuarios
             WHERE id_usuario = ? AND rol = 'CONDUCTOR'
             LIMIT 1"
        );
        $stSelect->execute([$idUsuario]);
        $user = $stSelect->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            return ['ok' => false, 'mensaje' => 'No se encontró la cuenta del conductor seleccionada.'];
        }

        if (!password_verify($passwordCuenta, (string)$user['password_hash'])) {
            return ['ok' => false, 'mensaje' => 'La contraseña ingresada no coincide con la de la cuenta "' . $user['usuario'] . '". No se eliminó el registro.'];
        }

        try {
            $this->db->beginTransaction();

            $stAlertas = $this->db->prepare(
                "DELETE a FROM alertas a
                 INNER JOIN sesiones s ON s.id_sesion = a.id_sesion
                 WHERE s.id_usuario = ?"
            );
            $stAlertas->execute([$idUsuario]);

            $stSesiones = $this->db->prepare("DELETE FROM sesiones WHERE id_usuario = ?");
            $stSesiones->execute([$idUsuario]);

            try {
                $stVeh = $this->db->prepare("UPDATE vehiculos SET id_conductor = NULL WHERE id_conductor = ?");
                $stVeh->execute([$idUsuario]);
            } catch (PDOException $ignored) {
            }

            $stDelUser = $this->db->prepare("DELETE FROM usuarios WHERE id_usuario = ? AND rol = 'CONDUCTOR'");
            $stDelUser->execute([$idUsuario]);

            $this->db->commit();

            return [
                'ok'      => true,
                'mensaje' => 'La cuenta "' . $user['usuario'] . '" fue eliminada por completo de la base de datos.',
                'usuario' => (string)$user['usuario'],
                'correo'  => $user['correo'] ?? null,
            ];
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('[VIGIA ADMIN DELETE] ' . $e->getMessage());
            return ['ok' => false, 'mensaje' => 'No se pudo eliminar la cuenta porque tiene registros vinculados en el sistema.'];
        }
    }
}