<?php

namespace App\Util\Import\Excell\Producto;

use App\Models\Sunat\SunatProducto;
use App\Producto;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class ImportClasificadorUnspscExcell
{
  /**
   * @var string
   */
  protected $filePath;

  /**
   * @var string
   */
  protected $empcodi;

  /**
   * @var array
   */
  protected $errors = [];

  /**
   * @var int
   */
  protected $updatedCount = 0;

  public function __construct(string $filePath, string $empcodi = null)
  {
    $this->filePath = $filePath;
    $this->empcodi = $empcodi ?? empcodi();
  }

  /**
   * Procesa, valida e importa los códigos UNSPSC dentro de una transacción.
   *
   * @return array{success: bool, errors: array, updated: int}
   */
  public function handle()
  {
    $this->errors = [];
    $this->updatedCount = 0;

    $sheet = $this->loadFirstSheet();
    if ($sheet === null) {
      return $this->result(false);
    }

    $highestRow = (int) $sheet->getHighestDataRow();
    $highestCol = $sheet->getHighestDataColumn();

    if ($highestRow < 1) {
      $this->errors[] = 'El archivo Excel está vacío.';
      return $this->result(false);
    }

    $columns = $this->resolveRequiredColumns($sheet, $highestCol);
    if ($columns === null) {
      return $this->result(false);
    }

    if ($highestRow < 2) {
      $this->errors[] = 'El archivo Excel no contiene filas de productos después del encabezado.';
      return $this->result(false);
    }

    $parsed = $this->extractRows($sheet, $highestRow, $highestCol, $columns);

    if (!$parsed['hasAnyDataRow']) {
      $this->errors[] = 'El archivo Excel no contiene filas de productos después del encabezado.';
      return $this->result(false);
    }

    $rowsToProcess = $parsed['rows'];

    if (count($rowsToProcess) === 0) {
      $this->errors[] = 'Ninguna fila tiene valor en la columna "Código UNSPSC" para actualizar.';
      return $this->result(false);
    }

    $validatedUpdates = $this->validateRows($rowsToProcess);

    if (!empty($this->errors)) {
      return $this->result(false);
    }

    $this->persistUpdates($validatedUpdates);

    return $this->result(true);
  }

  protected function loadFirstSheet()
  {
    if (!file_exists($this->filePath) || filesize($this->filePath) === 0) {
      $this->errors[] = 'El archivo Excel está vacío.';
      return null;
    }

    try {
      $spreadsheet = null;
      Excel::load($this->filePath, function ($reader) use (&$spreadsheet) {
        $spreadsheet = $reader->getExcel();
      });

      if (!$spreadsheet || $spreadsheet->getSheetCount() === 0) {
        $this->errors[] = 'El archivo Excel no contiene hojas válidas.';
        return null;
      }

      return $spreadsheet->getSheet(0);
    } catch (\Throwable $e) {
      $this->errors[] = 'No se pudo leer el archivo Excel: ' . $e->getMessage();
      return null;
    }
  }

  protected function resolveRequiredColumns($sheet, string $highestCol)
  {
    $highestColIndex = \PHPExcel_Cell::columnIndexFromString($highestCol);
    $headerMap = [];

    for ($colIdx = 0; $colIdx < $highestColIndex; $colIdx++) {
      $colLetter = \PHPExcel_Cell::stringFromColumnIndex($colIdx);
      $rawHeader = $this->readCellString($sheet->getCell($colLetter . '1'));
      $normalized = $this->normalizeHeader($rawHeader);

      if ($normalized !== '') {
        $headerMap[$normalized] = $colLetter;
      }
    }

    if (empty($headerMap)) {
      $this->errors[] = 'El archivo Excel está vacío o no tiene encabezados en la fila 1.';
      return null;
    }

    $colId = $headerMap['id_producto'] ?? null;
    $colCodigo = $headerMap['codigo_producto'] ?? null;
    $colUnspsc = $headerMap['codigo_unspsc'] ?? null;

    $missing = [];
    if (!$colId) {
      $missing[] = 'Id Producto';
    }
    if (!$colCodigo) {
      $missing[] = 'Codigo Producto';
    }
    if (!$colUnspsc) {
      $missing[] = 'Código UNSPSC';
    }

    if (!empty($missing)) {
      $this->errors[] = 'El archivo no tiene las columnas requeridas en la fila 1: ' . implode(', ', $missing) . '.';
      return null;
    }

    return [
      'id' => $colId,
      'codigo' => $colCodigo,
      'unspsc' => $colUnspsc,
    ];
  }

  protected function extractRows($sheet, int $highestRow, string $highestCol, array $columns)
  {
    $highestColIndex = \PHPExcel_Cell::columnIndexFromString($highestCol);
    $hasAnyDataRow = false;
    $rows = [];

    for ($rowNum = 2; $rowNum <= $highestRow; $rowNum++) {
      $rowNonEmpty = false;
      for ($colIdx = 0; $colIdx < $highestColIndex; $colIdx++) {
        $colLetter = \PHPExcel_Cell::stringFromColumnIndex($colIdx);
        if ($this->readCellString($sheet->getCell($colLetter . $rowNum)) !== '') {
          $rowNonEmpty = true;
          break;
        }
      }

      if (!$rowNonEmpty) {
        continue;
      }

      $hasAnyDataRow = true;

      $unspsc = $this->readCellString($sheet->getCell($columns['unspsc'] . $rowNum));
      if ($unspsc === '') {
        // Ignorar filas sin Código UNSPSC: no validarlas ni modificar BD
        continue;
      }

      $rows[] = [
        'row' => $rowNum,
        'id' => $this->readCellString($sheet->getCell($columns['id'] . $rowNum)),
        'codigo' => $this->readCellString($sheet->getCell($columns['codigo'] . $rowNum)),
        'unspsc' => $unspsc,
      ];
    }

    return [
      'hasAnyDataRow' => $hasAnyDataRow,
      'rows' => $rows,
    ];
  }

  protected function validateRows(array $rows)
  {
    $ids = [];
    $unspscCodes = [];

    foreach ($rows as $row) {
      if ($row['id'] !== '') {
        $ids[] = $row['id'];
      }
      if ($row['unspsc'] !== '') {
        $unspscCodes[] = $row['unspsc'];
      }
    }

    $ids = array_values(array_unique($ids));
    $unspscCodes = array_values(array_unique($unspscCodes));

    // Productos activos de la empresa actual (global scopes empresa + noEliminados activos, más filtro explícito por empcodi)
    $productosMap = count($ids)
      ? Producto::where('empcodi', $this->empcodi)
        ->whereIn('ID', $ids)
        ->get(['ID', 'ProCodi'])
        ->keyBy(function ($item) {
          return (string) $item->ID;
        })
      : collect();

    $validSunatSet = count($unspscCodes)
      ? array_flip(SunatProducto::whereIn('id', $unspscCodes)->pluck('id')->map(function ($id) {
          return (string) $id;
        })->toArray())
      : [];

    $seenIds = [];
    $seenCodigos = [];
    $updates = [];

    foreach ($rows as $row) {
      $rowNum = $row['row'];
      $id = $row['id'];
      $codigo = $row['codigo'];
      $unspsc = $row['unspsc'];
      $rowHasError = false;

      if ($id === '' || $codigo === '') {
        $this->errors[] = "Fila {$rowNum}: Debe indicar tanto 'Id Producto' como 'Codigo Producto'.";
        $rowHasError = true;
      }

      // Validar repetidos en el archivo
      if ($id !== '') {
        if (isset($seenIds[$id])) {
          $this->errors[] = "Fila {$rowNum}: El producto con ID '{$id}' está repetido en el archivo (primera aparición en fila {$seenIds[$id]}).";
          $rowHasError = true;
        } else {
          $seenIds[$id] = $rowNum;
        }
      }

      if ($codigo !== '') {
        $codigoKey = mb_strtoupper($codigo, 'UTF-8');
        if (isset($seenCodigos[$codigoKey])) {
          $this->errors[] = "Fila {$rowNum}: El producto con Código '{$codigo}' está repetido en el archivo (primera aparición en fila {$seenCodigos[$codigoKey]}).";
          $rowHasError = true;
        } else {
          $seenCodigos[$codigoKey] = $rowNum;
        }
      }

      // Validar existencia en empresa actual (ID + Codigo + Empresa)
      $producto = $id !== '' ? $productosMap->get((string) $id) : null;
      if (!$producto) {
        if ($id !== '') {
          $this->errors[] = "Fila {$rowNum}: El producto con ID '{$id}' no existe en la empresa actual.";
          $rowHasError = true;
        }
      } elseif ($codigo !== '' && mb_strtoupper(trim((string) $producto->ProCodi), 'UTF-8') !== mb_strtoupper($codigo, 'UTF-8')) {
        $this->errors[] = "Fila {$rowNum}: El Código '{$codigo}' no coincide con el producto ID '{$id}' de la empresa actual (código esperado: '{$producto->ProCodi}').";
        $rowHasError = true;
      }

      // Validar existencia en sunat_productos.id
      if (!isset($validSunatSet[$unspsc])) {
        $this->errors[] = "Fila {$rowNum}: El código UNSPSC '{$unspsc}' no existe en el catálogo SUNAT (sunat_productos).";
        $rowHasError = true;
      }

      if (!$rowHasError && $producto) {
        $updates[] = [
          'id' => $producto->ID,
          'procodi' => $producto->ProCodi,
          'unspsc' => $unspsc,
        ];
      }
    }

    return $updates;
  }

  protected function persistUpdates(array $updates)
  {
    $user = auth()->check() ? auth()->user()->usulogi : null;
    $host = gethostname();
    $now = Carbon::now();

    DB::connection('tenant')->transaction(function () use ($updates, $user, $host, $now) {
      foreach ($updates as $item) {
        Producto::where('empcodi', $this->empcodi)
          ->where('ID', $item['id'])
          ->where('ProCodi', $item['procodi'])
          ->update([
            'profoto2' => $item['unspsc'],
            'User_Modi' => $user,
            'User_EModi' => $host,
            'User_FModi' => $now,
          ]);
      }
    });

    $this->updatedCount = count($updates);
  }

  protected function readCellString($cell): string
  {
    if ($cell === null) {
      return '';
    }

    $value = $cell->getCalculatedValue();
    if ($value === null) {
      return '';
    }

    if (is_string($value)) {
      return trim($value);
    }

    if (is_int($value)) {
      return (string) $value;
    }

    if (is_float($value)) {
      $formatted = trim((string) $cell->getFormattedValue());
      if ($formatted !== '' && preg_match('/^\d+$/', $formatted)) {
        return $formatted;
      }
      if (floor($value) == $value) {
        return sprintf('%.0f', $value);
      }
      return trim((string) $value);
    }

    return trim((string) $value);
  }

  protected function normalizeHeader(string $header): string
  {
    $header = mb_strtolower(trim($header), 'UTF-8');
    $replacements = [
      'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a',
      'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
      'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
      'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o',
      'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
      'ñ' => 'n',
    ];
    $header = strtr($header, $replacements);
    $header = preg_replace('/[^a-z0-9]+/', '_', $header);
    return trim($header, '_');
  }

  protected function result(bool $success): array
  {
    return [
      'success' => $success,
      'errors' => $this->errors,
      'updated' => $this->updatedCount,
    ];
  }
}
