<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use RuntimeException;
use Throwable;

/// Aplica las migraciones SQL de la carpeta en orden de nombre (0001_, 0002_, ...).
/// Cada archivo corre en una transacción y queda registrado en schema_migrations con
/// su suma SHA-256: si un archivo ya aplicado cambia, el proceso se detiene.
final class Migrator
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly string $directorio,
    ) {
    }

    /** @return list<string> migraciones aplicadas en esta ejecución */
    public function migrar(): array
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                version     text PRIMARY KEY,
                checksum    text NOT NULL,
                applied_at  timestamptz NOT NULL DEFAULT now()
            )'
        );

        $aplicadas = $this->pdo
            ->query('SELECT version, checksum FROM schema_migrations')
            ->fetchAll(PDO::FETCH_KEY_PAIR);

        $nuevas = [];
        foreach ($this->archivos() as $nombre => $ruta) {
            $sql = (string) file_get_contents($ruta);
            $checksum = hash('sha256', $sql);

            if (isset($aplicadas[$nombre])) {
                if ($aplicadas[$nombre] !== $checksum) {
                    throw new RuntimeException("La migración $nombre cambió después de aplicarse. No se puede continuar.");
                }
                continue;
            }

            $this->aplicar($nombre, $sql, $checksum);
            $nuevas[] = $nombre;
        }

        return $nuevas;
    }

    private function aplicar(string $nombre, string $sql, string $checksum): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->pdo->exec($sql);
            $registro = $this->pdo->prepare(
                'INSERT INTO schema_migrations (version, checksum) VALUES (:version, :checksum)'
            );
            $registro->execute(['version' => $nombre, 'checksum' => $checksum]);
            $this->pdo->commit();
        } catch (Throwable $error) {
            $this->pdo->rollBack();
            throw new RuntimeException("Falló la migración $nombre: " . $error->getMessage(), 0, $error);
        }
    }

    /** @return array<string, string> nombre de archivo => ruta, ordenado por nombre */
    private function archivos(): array
    {
        $rutas = glob($this->directorio . '/*.sql') ?: [];
        sort($rutas, SORT_STRING);

        $archivos = [];
        foreach ($rutas as $ruta) {
            $archivos[basename($ruta)] = $ruta;
        }

        return $archivos;
    }
}
