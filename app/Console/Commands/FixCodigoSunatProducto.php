<?php

namespace App\Console\Commands;

use App\Empresa;
use App\Jobs\Admin\ActiveEmpresaTenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class FixCodigoSunatProducto extends Command
{
  /**
   * The name and signature of the console command.
   *
   * @var string
   */
  protected $signature = 'system_task:fix_codigo_productos
                          {--empresa= : Código de empresa específico a procesar}
                          {--dry-run : Solo muestra cuántos registros inválidos existen sin actualizarlos}';

  /**
   * The console command description.
   *
   * @var string
   */
  protected $description = 'Corregir Codigos sunat de productos si no son correctos';

  public function __construct()
  {
    parent::__construct();
  }

  public function handle()
  {
    $systemConn = DB::connection('system');
    $systemDb = $systemConn->getDatabaseName();
    $sunatMeta = $this->getColumnCollation($systemConn, 'sunat_productos', 'id');

    $empcodiFilter = $this->option('empresa');
    $dryRun = (bool) $this->option('dry-run');

    $empresasQuery = Empresa::query();
    if ($empcodiFilter) {
      $empresasQuery->where('empcodi', $empcodiFilter);
    }

    $totalEmpresas = 0;
    $totalActualizados = 0;

    $empresasQuery->orderBy('empcodi')->chunk(50, function ($empresas) use (
      $systemDb,
      $sunatMeta,
      $dryRun,
      &$totalEmpresas,
      &$totalActualizados
    ) {
      foreach ($empresas as $empresa) {
        $totalEmpresas++;
        $empcodi = $empresa->empcodi;

        try {
          if (!$empresa->getWebsite()) {
            $this->warn("Empresa {$empcodi}: sin base de datos tenant configurada, omitida.");
            continue;
          }

          (new ActiveEmpresaTenant($empresa))->handle();

          $tenantConn = DB::connection('tenant');
          $affected = $this->fixProductosEmpresa($tenantConn, $systemDb, $sunatMeta, $empcodi, $dryRun);
          $totalActualizados += $affected;

          if ($affected > 0) {
            $accion = $dryRun ? 'inválido(s) encontrado(s)' : 'actualizado(s) a blanco';
            $this->info("Empresa {$empcodi}: {$affected} producto(s) {$accion}.");
          }
        } catch (\Throwable $e) {
          $msg = sprintf('Error en empresa %s: %s', $empcodi, $e->getMessage());
          $this->error($msg);
          Log::error('@FIX_CODIGO_SUNAT_PRODUCTO ' . $msg);
        }
      }
    });

    $resumenAccion = $dryRun ? 'encontrados para limpiar' : 'actualizados';
    $this->info("Proceso finalizado. Empresas revisadas: {$totalEmpresas}. Productos {$resumenAccion}: {$totalActualizados}.");
  }

  /**
   * Ejecuta un único SQL óptimo con LEFT JOIN contra sunat_productos (PK eq_ref + Not exists).
   */
  public function fixProductosEmpresa($tenantConn, string $systemDb, array $sunatMeta, string $empcodi, bool $dryRun = false): int
  {
    $productoMeta = $this->getColumnCollation($tenantConn, 'productos', 'profoto2');

    // Si la collation del tenant difiere de sunat_productos.id, convertimos el lado de p.profoto2
    // para evitar "Illegal mix of collations" manteniendo el uso del índice PRIMARY en sp.id.
    $joinExpr = ($productoMeta['collation'] === $sunatMeta['collation'])
      ? 'p.profoto2'
      : sprintf('CONVERT(p.profoto2 USING %s) COLLATE %s', $sunatMeta['charset'], $sunatMeta['collation']);

    if ($dryRun) {
      $sql = "
        SELECT COUNT(*) AS total
        FROM productos AS p
        LEFT JOIN `{$systemDb}`.`sunat_productos` AS sp
          ON sp.id = {$joinExpr}
        WHERE p.empcodi = ?
          AND p.profoto2 IS NOT NULL
          AND TRIM(p.profoto2) != ''
          AND sp.id IS NULL
      ";

      $row = $tenantConn->selectOne($sql, [$empcodi]);
      return (int) ($row->total ?? 0);
    }

    $sql = "
      UPDATE productos AS p
      LEFT JOIN `{$systemDb}`.`sunat_productos` AS sp
        ON sp.id = {$joinExpr}
      SET p.profoto2 = ''
      WHERE p.empcodi = ?
        AND p.profoto2 IS NOT NULL
        AND TRIM(p.profoto2) != ''
        AND sp.id IS NULL
    ";

    return (int) $tenantConn->affectingStatement($sql, [$empcodi]);
  }

  protected function getColumnCollation($connection, string $table, string $column): array
  {
    $col = $connection->selectOne("SHOW FULL COLUMNS FROM `{$table}` WHERE Field = ?", [$column]);
    $collation = ($col && !empty($col->Collation)) ? $col->Collation : 'utf8mb4_unicode_ci';
    $charset = explode('_', $collation)[0];

    return [
      'collation' => $collation,
      'charset' => $charset,
    ];
  }
}
