<?php

namespace App\Util\ExcellGenerator;

use App\Models\Sunat\SunatProducto;
use Illuminate\Database\Eloquent\Builder;

class ClasificadorUnspscExcell extends ExcellGenerator
{
  const HEADERS = [
    'Id Producto',
    'Codigo Producto',
    'Grupo',
    'Familia',
    'Marca',
    'Nombre Producto',
    'Código UNSPSC',
    'Descripción UNSPSC (opcional)',
  ];

  /**
   * @var Builder
   */
  protected $query;

  public function __construct(Builder $query, string $customName = null)
  {
    $name = $customName ?? sprintf('clasificador_unspsc_%s_%s', get_ruc(), date('Ymd_His'));
    parent::__construct([], true, $name);
    $this->query = $query;
  }

  public function procces(&$excel)
  {
    $excel->setTitle('Clasificador UNSPSC');
    $excel->setCreator('Sainfo ERP')->setCompany('Sainfo ERP');

    $excel->sheet('Productos UNSPSC', function ($sheet) {
      $sheet->setFontFamily('Calibri');
      $sheet->setFontSize(10);

      // Fila 1: encabezados exactos requeridos
      $sheet->row(1, self::HEADERS);
      $sheet->row(1, function ($row) {
        $row->setBackground('#1f4e78');
        $row->setFontColor('#ffffff');
        $row->setFontWeight('bold');
      });

      $rowNum = 2;

      $this->query->chunk(500, function ($productos) use ($sheet, &$rowNum) {
        $codes = $productos
          ->pluck('profoto2')
          ->map(function ($code) {
            return trim((string) $code);
          })
          ->filter()
          ->unique()
          ->values()
          ->toArray();

        $sunatMap = count($codes)
          ? SunatProducto::whereIn('id', $codes)->pluck('descripcion', 'id')->toArray()
          : [];

        foreach ($productos as $producto) {
          $unspscCode = trim((string) $producto->profoto2);
          $unspscDesc = $unspscCode !== '' ? ($sunatMap[$unspscCode] ?? '') : '';

          $sheet->setCellValueExplicit('A' . $rowNum, (string) $producto->ID, \PHPExcel_Cell_DataType::TYPE_STRING);
          $sheet->setCellValueExplicit('B' . $rowNum, (string) $producto->ProCodi, \PHPExcel_Cell_DataType::TYPE_STRING);
          $sheet->setCellValue('C' . $rowNum, (string) ($producto->grupo_nombre ?? ''));
          $sheet->setCellValue('D' . $rowNum, (string) ($producto->familia_nombre ?? ''));
          $sheet->setCellValue('E' . $rowNum, (string) ($producto->marca_nombre ?? ''));
          $sheet->setCellValue('F' . $rowNum, (string) ($producto->ProNomb ?? ''));
          $sheet->setCellValueExplicit('G' . $rowNum, $unspscCode, \PHPExcel_Cell_DataType::TYPE_STRING);
          $sheet->setCellValue('H' . $rowNum, (string) $unspscDesc);

          $rowNum++;
        }
      });

      $lastDataRow = max(2, $rowNum - 1);
      $sheet->getStyle('B2:B' . $lastDataRow)->getNumberFormat()->setFormatCode(\PHPExcel_Style_NumberFormat::FORMAT_TEXT);
      $sheet->getStyle('G2:G' . $lastDataRow)->getNumberFormat()->setFormatCode(\PHPExcel_Style_NumberFormat::FORMAT_TEXT);

      $sheet->setAutoSize(true);
    });
  }
}
