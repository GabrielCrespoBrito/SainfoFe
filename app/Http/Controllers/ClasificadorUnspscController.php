<?php

namespace App\Http\Controllers;

use App\Familia;
use App\Grupo;
use App\Marca;
use App\Models\Sunat\SunatProducto;
use App\Models\Sunat\SunatSegmento;
use App\Producto;
use App\Util\ExcellGenerator\ClasificadorUnspscExcell;
use App\Util\Import\Excell\Producto\ImportClasificadorUnspscExcell;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClasificadorUnspscController extends Controller
{
  public function __construct()
  {
    $this->middleware(p_midd('A_INDEX', 'R_PRODUCTO'))->only([
      'index',
      'getFamilias',
      'getProductos',
      'exportExcel',
      'searchSunatFamilias',
      'searchSunatClases',
      'searchSunatProductos',
    ]);
    $this->middleware(p_midd('A_EDIT', 'R_PRODUCTO'))->only([
      'importExcel',
      'assignManual',
    ]);
  }

  public function index(Request $request)
  {
    $empcodi = empcodi();
    $tipo = $request->input('tipo') === 'manual' ? 'manual' : 'excell';

    $grupos = Grupo::where('empcodi', $empcodi)
      ->where(function ($q) {
        $q->whereNull('UDelete')->orWhere('UDelete', '!=', '*');
      })
      ->orderBy('GruNomb')
      ->get(['GruCodi', 'GruNomb']);

    $marcas = Marca::where('empcodi', $empcodi)
      ->where(function ($q) {
        $q->whereNull('UDelete')->orWhere('UDelete', '!=', '*');
      })
      ->orderBy('MarNomb')
      ->get(['MarCodi', 'MarNomb']);

    $segmentos = SunatSegmento::orderBy('id')->get(['id', 'descripcion']);

    return view('productos.clasificador_unspsc.index', [
      'tipo' => $tipo,
      'grupos' => $grupos,
      'marcas' => $marcas,
      'segmentos' => $segmentos,
      'sinUnspscDefault' => true,
    ]);
  }

  public function getFamilias(Request $request)
  {
    $grupo = trim((string) $request->input('grupo', ''));
    if ($grupo === '') {
      return response()->json([]);
    }

    $familias = Familia::where('empcodi', empcodi())
      ->where('gruCodi', $grupo)
      ->where(function ($q) {
        $q->whereNull('UDelete')->orWhere('UDelete', '!=', '*');
      })
      ->orderBy('famNomb')
      ->get(['famCodi', 'famNomb']);

    return response()->json($familias);
  }

  public function getProductos(Request $request)
  {
    $paginator = $this->buildFilteredProductsQuery($request)->paginate(100);
    $items = collect($paginator->items());

    $codes = $items->pluck('profoto2')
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

    $data = $items->map(function ($item) use ($sunatMap) {
      $code = trim((string) $item->profoto2);
      return [
        'ID' => $item->ID,
        'ProCodi' => $item->ProCodi,
        'grupo' => $item->grupo_nombre ?? '',
        'familia' => $item->familia_nombre ?? '',
        'marca' => $item->marca_nombre ?? '',
        'unidad' => $item->unpcodi ?? '',
        'ProNomb' => $item->ProNomb ?? '',
        'profoto2' => $code,
        'unspsc_descripcion' => $code !== '' ? ($sunatMap[$code] ?? '') : '',
      ];
    })->values();

    return response()->json([
      'data' => $data,
      'current_page' => $paginator->currentPage(),
      'last_page' => $paginator->lastPage(),
      'per_page' => $paginator->perPage(),
      'total' => $paginator->total(),
      'from' => $paginator->firstItem(),
      'to' => $paginator->lastItem(),
    ]);
  }

  public function exportExcel(Request $request)
  {
    set_time_limit(300);

    $query = $this->buildFilteredProductsQuery($request);
    // dd($query->get());
    $generator = new ClasificadorUnspscExcell($query);
    $generator->generate()->export();
  }

  public function importExcel(Request $request)
  {
    $validator = \Validator::make($request->all(), [
      'archivo' => 'required|file|mimes:xlsx,xls',
    ], [
      'archivo.required' => 'Debe seleccionar un archivo Excel para importar.',
      'archivo.file' => 'El archivo enviado no es válido.',
      'archivo.mimes' => 'El archivo debe tener formato .xlsx o .xls.',
    ]);

    if ($validator->fails()) {
      $errors = $validator->errors()->all();
      if ($request->ajax() || $request->wantsJson()) {
        return response()->json([
          'success' => false,
          'message' => 'Error de validación en el archivo.',
          'errors' => $errors,
        ], 422);
      }

      return redirect()
        ->route('productos.clasificador_unspsc', ['tipo' => 'excell'])
        ->with('unspsc_import_errors', $errors);
    }

    set_time_limit(600);

    $importer = new ImportClasificadorUnspscExcell(
      $request->file('archivo')->getRealPath(),
      empcodi()
    );
    $result = $importer->handle();

    if ($result['success']) {
      $message = sprintf(
        'Importación completada. Se actualizaron %d producto(s) correctamente.',
        $result['updated']
      );

      if ($request->ajax() || $request->wantsJson()) {
        return response()->json([
          'success' => true,
          'message' => $message,
          'updated' => $result['updated'],
        ]);
      }

      noti()->success('Acción exitosa', $message);
      return redirect()
        ->route('productos.clasificador_unspsc', ['tipo' => 'excell'])
        ->with('unspsc_import_success', $message);
    }

    if ($request->ajax() || $request->wantsJson()) {
      return response()->json([
        'success' => false,
        'message' => 'El archivo contiene errores de validación. No se realizó ninguna actualización.',
        'errors' => $result['errors'],
      ], 422);
    }

    return redirect()
      ->route('productos.clasificador_unspsc', ['tipo' => 'excell'])
      ->with('unspsc_import_errors', $result['errors']);
  }

  public function assignManual(Request $request)
  {
    $validator = \Validator::make($request->all(), [
      'sunat_producto_id' => 'required|string',
      'producto_ids' => 'required|array|min:1',
      'producto_ids.*' => 'required',
    ], [
      'sunat_producto_id.required' => 'Debe seleccionar un código UNSPSC (Producto SUNAT).',
      'producto_ids.required' => 'Debe seleccionar al menos un producto de la tabla.',
      'producto_ids.min' => 'Debe seleccionar al menos un producto de la tabla.',
    ]);

    if ($validator->fails()) {
      return response()->json([
        'success' => false,
        'message' => $validator->errors()->first(),
        'errors' => $validator->errors()->all(),
      ], 422);
    }

    $sunatId = trim((string) $request->input('sunat_producto_id'));
    $sunatProducto = SunatProducto::where('id', $sunatId)->first();

    if (!$sunatProducto) {
      return response()->json([
        'success' => false,
        'message' => "El código UNSPSC '{$sunatId}' no existe en el catálogo SUNAT.",
      ], 422);
    }

    $productoIds = array_values(array_unique(array_map('strval', $request->input('producto_ids', []))));
    $empcodi = empcodi();

    $productosExistentes = Producto::where('empcodi', $empcodi)
      ->whereIn('ID', $productoIds)
      ->pluck('ID')
      ->map(function ($id) {
        return (string) $id;
      })
      ->toArray();

    if (count($productosExistentes) === 0) {
      return response()->json([
        'success' => false,
        'message' => 'No se encontraron productos válidos de la empresa actual para actualizar.',
      ], 422);
    }

    $user = auth()->check() ? auth()->user()->usulogi : null;
    $host = gethostname();
    $now = Carbon::now();

    $updated = DB::connection('tenant')->transaction(function () use ($empcodi, $productosExistentes, $sunatId, $user, $host, $now) {
      return Producto::where('empcodi', $empcodi)
        ->whereIn('ID', $productosExistentes)
        ->update([
          'profoto2' => $sunatId,
          'User_Modi' => $user,
          'User_EModi' => $host,
          'User_FModi' => $now,
        ]);
    });

    return response()->json([
      'success' => true,
      'message' => sprintf(
        'Código UNSPSC %s (%s) asignado a %d producto(s).',
        $sunatProducto->id,
        $sunatProducto->descripcion,
        $updated
      ),
      'updated' => $updated,
      'sunat' => [
        'id' => $sunatProducto->id,
        'descripcion' => $sunatProducto->descripcion,
      ],
    ]);
  }

  public function searchSunatFamilias(Request $request)
  {
    $term = trim((string) $request->input('q', ''));
    $segmentoId = trim((string) $request->input('segmento_id', ''));

    $query = DB::connection('system')
      ->table('sunat_familias as f')
      ->join('sunat_segmentos as s', 's.id', '=', 'f.segmento_id')
      ->select([
        'f.id',
        'f.descripcion',
        'f.segmento_id',
        's.descripcion as segmento_descripcion',
      ]);

    if ($segmentoId !== '') {
      $query->where('f.segmento_id', $segmentoId);
    }

    if ($term !== '') {
      $query->where(function ($q) use ($term) {
        $q->where('f.id', 'like', "%{$term}%")
          ->orWhere('f.descripcion', 'like', "%{$term}%");
      });
    }

    $rows = $query->orderBy('f.id')
      ->limit($term === '' ? 10 : 20)
      ->get();

    $results = $rows->map(function ($row) {
      return [
        'id' => (string) $row->id,
        'text' => $row->id . ' - ' . $row->descripcion,
        'segmento_id' => (string) $row->segmento_id,
        'segmento_text' => $row->segmento_id . ' - ' . $row->segmento_descripcion,
      ];
    })->values();

    return response()->json(['results' => $results]);
  }

  public function searchSunatClases(Request $request)
  {
    $term = trim((string) $request->input('q', ''));
    $familiaId = trim((string) $request->input('familia_id', ''));
    $segmentoId = trim((string) $request->input('segmento_id', ''));

    $query = DB::connection('system')
      ->table('sunat_clases as c')
      ->join('sunat_familias as f', 'f.id', '=', 'c.familia_id')
      ->join('sunat_segmentos as s', 's.id', '=', 'f.segmento_id')
      ->select([
        'c.id',
        'c.descripcion',
        'c.familia_id',
        'f.descripcion as familia_descripcion',
        'f.segmento_id',
        's.descripcion as segmento_descripcion',
      ]);

    if ($familiaId !== '') {
      $query->where('c.familia_id', $familiaId);
    } elseif ($segmentoId !== '') {
      $query->where('f.segmento_id', $segmentoId);
    }

    if ($term !== '') {
      $query->where(function ($q) use ($term) {
        $q->where('c.id', 'like', "%{$term}%")
          ->orWhere('c.descripcion', 'like', "%{$term}%");
      });
    }

    $rows = $query->orderBy('c.id')
      ->limit($term === '' ? 10 : 20)
      ->get();

    $results = $rows->map(function ($row) {
      return [
        'id' => (string) $row->id,
        'text' => $row->id . ' - ' . $row->descripcion,
        'familia_id' => (string) $row->familia_id,
        'familia_text' => $row->familia_id . ' - ' . $row->familia_descripcion,
        'segmento_id' => (string) $row->segmento_id,
        'segmento_text' => $row->segmento_id . ' - ' . $row->segmento_descripcion,
      ];
    })->values();

    return response()->json(['results' => $results]);
  }

  public function searchSunatProductos(Request $request)
  {
    $term = trim((string) $request->input('q', ''));
    $claseId = trim((string) $request->input('clase_id', ''));
    $familiaId = trim((string) $request->input('familia_id', ''));
    $segmentoId = trim((string) $request->input('segmento_id', ''));

    $query = DB::connection('system')
      ->table('sunat_productos as p')
      ->join('sunat_clases as c', 'c.id', '=', 'p.clase_id')
      ->join('sunat_familias as f', 'f.id', '=', 'c.familia_id')
      ->join('sunat_segmentos as s', 's.id', '=', 'f.segmento_id')
      ->select([
        'p.id',
        'p.descripcion',
        'p.clase_id',
        'c.descripcion as clase_descripcion',
        'c.familia_id',
        'f.descripcion as familia_descripcion',
        'f.segmento_id',
        's.descripcion as segmento_descripcion',
      ]);

    if ($claseId !== '') {
      $query->where('p.clase_id', $claseId);
    } elseif ($familiaId !== '') {
      $query->where('c.familia_id', $familiaId);
    } elseif ($segmentoId !== '') {
      $query->where('f.segmento_id', $segmentoId);
    }

    if ($term !== '') {
      $query->where(function ($q) use ($term) {
        $q->where('p.id', 'like', "%{$term}%")
          ->orWhere('p.descripcion', 'like', "%{$term}%");
      });
    }

    $rows = $query->orderBy('p.id')
      ->limit($term === '' ? 10 : 20)
      ->get();

    $results = $rows->map(function ($row) {
      return [
        'id' => (string) $row->id,
        'text' => $row->id . ' - ' . $row->descripcion,
        'clase_id' => (string) $row->clase_id,
        'clase_text' => $row->clase_id . ' - ' . $row->clase_descripcion,
        'familia_id' => (string) $row->familia_id,
        'familia_text' => $row->familia_id . ' - ' . $row->familia_descripcion,
        'segmento_id' => (string) $row->segmento_id,
        'segmento_text' => $row->segmento_id . ' - ' . $row->segmento_descripcion,
      ];
    })->values();

    return response()->json(['results' => $results]);
  }

  /**
   * Construye la consulta base filtrada para la tabla manual y la exportación Excel.
   *
   * @return \Illuminate\Database\Eloquent\Builder
   */
  protected function buildFilteredProductsQuery(Request $request)
  {
    $empcodi = empcodi();

    $query = Producto::query()
      ->leftJoin('grupos', function ($join) {
        $join->on('grupos.GruCodi', '=', 'productos.grucodi')
          ->on('grupos.empcodi', '=', 'productos.empcodi');
      })
      ->leftJoin('familias', function ($join) {
        $join->on('familias.famCodi', '=', 'productos.famcodi')
          ->on('familias.gruCodi', '=', 'productos.grucodi')
          ->on('familias.empcodi', '=', 'productos.empcodi');
      })
      ->leftJoin('marca', function ($join) {
        $join->on('marca.MarCodi', '=', 'productos.marcodi')
          ->on('marca.empcodi', '=', 'productos.empcodi');
      })
      ->select([
        'productos.ID',
        'productos.ProCodi',
        'productos.ProNomb',
        'productos.unpcodi',
        'productos.profoto2',
        'productos.grucodi',
        'productos.famcodi',
        'productos.marcodi',
        'grupos.GruNomb as grupo_nombre',
        'familias.famNomb as familia_nombre',
        'marca.MarNomb as marca_nombre',
      ])
      ->where('productos.empcodi', $empcodi);


    $grupo = trim((string) $request->input('grupo', ''));
    $familia = trim((string) $request->input('familia', ''));
    $marca = trim((string) $request->input('marca', ''));
    $buscar = trim((string) $request->input('buscar', ''));
    $sinUnspsc = $request->input('sin_unspsc', '1');


    if ($grupo !== '') {
      $query->where('productos.grucodi', $grupo);
    }

    if ($familia !== '') {
      $query->where('productos.famcodi', $familia);
    }

    if ($marca !== '') {
      $query->where('productos.marcodi', $marca);
    }

    if ($buscar !== '') {
      $terms = $this->parseSearchTerms($buscar);
      if (count($terms) > 0) {
        $query->where(function ($outer) use ($terms) {
          foreach ($terms as $term) {
            $like = '%' . $term . '%';
            $outer->orWhere(function ($inner) use ($like) {
              $inner->where('productos.ProCodi', 'LIKE', $like)
                ->orWhere('productos.ProNomb', 'LIKE', $like);
            });
          }
        });
      }
    }



    if ($sinUnspsc === '1' || $sinUnspsc === 1 || $sinUnspsc === true || $sinUnspsc === 'true') {
      $query->where(function ($q) {
        $q->whereNull('productos.profoto2')
          ->orWhereRaw("TRIM(productos.profoto2) = ''");
      });
    }

    // dd( $grupo, $familia , $marca, $buscar, $sinUnspsc, $query->get());

    return $query->orderBy('productos.ID', 'asc');
  }

  /**
   * Separa términos por '|' ignorando espacios alrededor y segmentos vacíos.
   */
  protected function parseSearchTerms(string $buscar): array
  {
    $parts = explode('|', $buscar);
    $terms = [];

    foreach ($parts as $part) {
      $clean = trim($part);
      if ($clean !== '') {
        $terms[] = $clean;
      }
    }

    return array_values(array_unique($terms));
  }
}
