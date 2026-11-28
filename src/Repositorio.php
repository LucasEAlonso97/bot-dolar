<?php
declare(strict_types=1);

namespace BotDolar;

use PDO;

/** Todas las consultas a MySQL están acá. */
final class Repositorio
{
    private function db(): PDO
    {
        return Database::conexion();
    }

    // ---------- usuarios ----------

    public function registrarUsuario(int $chatId, string $nombre): void
    {
        $this->db()->prepare(
            'INSERT INTO usuarios (chat_id, nombre) VALUES (:id, :n)
             ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), activo = 1'
        )->execute([':id' => $chatId, ':n' => mb_substr($nombre, 0, 255)]);
    }

    public function desactivarUsuario(int $chatId): void
    {
        $this->db()->prepare('UPDATE usuarios SET activo = 0 WHERE chat_id = :id')->execute([':id' => $chatId]);
    }

    public function configurarResumen(int $chatId, ?string $hora): void
    {
        // Si la hora de hoy ya pasó, el primer resumen llega mañana.
        $yaPaso = $hora !== null && $hora <= date('H:i');
        $this->db()->prepare(
            'UPDATE usuarios SET resumen_hora = :h, ultimo_resumen = :u WHERE chat_id = :id'
        )->execute([
            ':h'  => $hora,
            ':u'  => $yaPaso ? date('Y-m-d') : null,
            ':id' => $chatId,
        ]);
    }

    public function horaResumen(int $chatId): ?string
    {
        $st = $this->db()->prepare('SELECT resumen_hora FROM usuarios WHERE chat_id = :id');
        $st->execute([':id' => $chatId]);
        $h = $st->fetchColumn();
        return $h ? substr((string) $h, 0, 5) : null;
    }

    /** Usuarios cuyo resumen ya es hora de mandar y todavía no lo recibieron hoy. */
    public function resumenesPendientes(): array
    {
        $st = $this->db()->prepare(
            'SELECT chat_id FROM usuarios
             WHERE activo = 1 AND resumen_hora IS NOT NULL AND resumen_hora <= :ahora
               AND (ultimo_resumen IS NULL OR ultimo_resumen < :hoy)'
        );
        $st->execute([':ahora' => date('H:i:s'), ':hoy' => date('Y-m-d')]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    public function marcarResumenEnviado(int $chatId): void
    {
        $this->db()->prepare('UPDATE usuarios SET ultimo_resumen = :hoy WHERE chat_id = :id')
             ->execute([':hoy' => date('Y-m-d'), ':id' => $chatId]);
    }

    // ---------- alertas ----------

    public function crearAlerta(int $chatId, string $casa, string $operador, float $valor): int
    {
        $this->db()->prepare(
            'INSERT INTO alertas (chat_id, casa, operador, valor) VALUES (:c, :casa, :op, :v)'
        )->execute([':c' => $chatId, ':casa' => $casa, ':op' => $operador, ':v' => $valor]);
        return (int) $this->db()->lastInsertId();
    }

    public function contarAlertasActivas(int $chatId): int
    {
        $st = $this->db()->prepare('SELECT COUNT(*) FROM alertas WHERE chat_id = :c AND activa = 1');
        $st->execute([':c' => $chatId]);
        return (int) $st->fetchColumn();
    }

    public function alertasDe(int $chatId): array
    {
        $st = $this->db()->prepare(
            'SELECT id, casa, operador, valor FROM alertas WHERE chat_id = :c AND activa = 1 ORDER BY id'
        );
        $st->execute([':c' => $chatId]);
        return $st->fetchAll();
    }

    public function borrarAlerta(int $chatId, int $id): bool
    {
        $st = $this->db()->prepare('DELETE FROM alertas WHERE id = :id AND chat_id = :c');
        $st->execute([':id' => $id, ':c' => $chatId]);
        return $st->rowCount() > 0;
    }

    public function alertasActivas(): array
    {
        return $this->db()->query(
            'SELECT a.id, a.chat_id, a.casa, a.operador, a.valor
             FROM alertas a JOIN usuarios u ON u.chat_id = a.chat_id
             WHERE a.activa = 1 AND u.activo = 1'
        )->fetchAll();
    }

    public function marcarAlertaDisparada(int $id): void
    {
        $this->db()->prepare('UPDATE alertas SET activa = 0, disparada_en = NOW() WHERE id = :id')
             ->execute([':id' => $id]);
    }

    // ---------- historial de cotizaciones ----------

    /** Guarda cada cotización solo si cambió respecto de la última registrada. */
    public function guardarCotizaciones(array $cotizaciones): void
    {
        $ultima = $this->db()->prepare(
            'SELECT compra, venta FROM cotizaciones WHERE casa = :c ORDER BY registrada_en DESC, id DESC LIMIT 1'
        );
        $insertar = $this->db()->prepare(
            'INSERT INTO cotizaciones (casa, compra, venta, registrada_en) VALUES (:c, :co, :v, :f)'
        );
        foreach ($cotizaciones as $casa => $d) {
            $ultima->execute([':c' => $casa]);
            $prev = $ultima->fetch();
            $igual = $prev
                && (float) $prev['venta'] === round($d['venta'], 2)
                && (float) $prev['compra'] === round((float) $d['compra'], 2);
            if (!$igual) {
                $insertar->execute([':c' => $casa, ':co' => $d['compra'], ':v' => $d['venta'], ':f' => date('Y-m-d H:i:s')]);
            }
        }
    }

    /** Último precio de venta registrado antes de hoy (el "cierre" de ayer) para cada casa. */
    public function cierresAnteriores(): array
    {
        $st = $this->db()->prepare(
            'SELECT c.casa, c.venta FROM cotizaciones c
             JOIN (SELECT casa, MAX(registrada_en) AS f FROM cotizaciones WHERE registrada_en < :hoy GROUP BY casa) u
               ON u.casa = c.casa AND u.f = c.registrada_en'
        );
        $st->execute([':hoy' => date('Y-m-d 00:00:00')]);
        $res = [];
        foreach ($st->fetchAll() as $r) {
            $res[$r['casa']] = (float) $r['venta'];
        }
        return $res;
    }

    // ---------- estado interno ----------

    public function leerEstado(string $clave, string $defecto = ''): string
    {
        $st = $this->db()->prepare('SELECT valor FROM estado WHERE clave = :k');
        $st->execute([':k' => $clave]);
        $v = $st->fetchColumn();
        return $v === false ? $defecto : (string) $v;
    }

    public function guardarEstado(string $clave, string $valor): void
    {
        $this->db()->prepare(
            'INSERT INTO estado (clave, valor) VALUES (:k, :v) ON DUPLICATE KEY UPDATE valor = VALUES(valor)'
        )->execute([':k' => $clave, ':v' => $valor]);
    }
}
