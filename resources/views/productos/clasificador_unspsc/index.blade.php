@extends('layouts.master')

@section('title', 'Clasificador UNSPSC')
@section('titulo_pagina', 'Clasificador UNSPSC')
@section('titulo_small', 'Asignación de códigos SUNAT (UNSPSC) a productos')

@section('bread')
  <li><a href="{{ route('productos.index') }}">Productos</a></li>
  <li class="active">Clasificador UNSPSC</li>
@endsection

@section('css')
  <link rel="stylesheet" type="text/css" href="{{ asset('plugins/select2/select2.css') }}">
  <style>
    .unspsc-mode-tabs {
      margin-bottom: 15px;
    }
    .unspsc-panel-card {
      border: 1px solid #d2d6de;
      border-radius: 3px;
      background: #fff;
      margin-bottom: 15px;
    }
    .unspsc-panel-card .panel-heading {
      background: #f7f7f7;
      border-bottom: 1px solid #d2d6de;
      padding: 10px 15px;
      font-weight: 600;
    }
    .unspsc-panel-card .panel-body {
      padding: 15px;
    }
    .select2-container {
      width: 100% !important;
    }
    .select2-container--default .select2-selection--single {
      height: 34px;
      border: 1px solid #d2d6de;
      border-radius: 0;
    }
    .select2-container--default .select2-selection--single .select2-selection__rendered {
      line-height: 32px;
      padding-left: 10px;
      padding-right: 26px;
    }
    .select2-container--default .select2-selection--single .select2-selection__arrow {
      height: 32px;
    }
    .sunat-producto-save-wrap {
      display: flex;
      align-items: flex-end;
      gap: 10px;
    }
    .sunat-producto-select-col {
      flex: 1 1 auto;
      min-width: 0;
    }
    .sunat-save-btn-col {
      flex: 0 0 auto;
    }
    #tabla_unspsc_manual th,
    #tabla_unspsc_manual td {
      vertical-align: middle;
    }
    .unspsc-row-selected {
      background-color: #ecf5ff !important;
    }
    .unspsc-help-text {
      display: block;
      margin-top: 4px;
      font-size: 12px;
      color: #666;
    }
    .unspsc-pagination-bar {
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
      gap: 10px;
      margin-top: 10px;
    }
    .unspsc-pagination-bar .pagination {
      margin: 0;
    }
    .unspsc-import-errors-list {
      max-height: 260px;
      overflow-y: auto;
      margin-top: 8px;
      margin-bottom: 0;
      padding-left: 20px;
    }
  </style>
@endsection

@section('contenido')
  {{-- Selector de Modo --}}
  <div class="unspsc-mode-tabs">
    <div class="btn-group" role="group" aria-label="Modo de clasificación">
      <button type="button"
              class="btn btn-flat js-switch-mode {{ $tipo === 'excell' ? 'btn-primary active' : 'btn-default' }}"
              data-mode="excell">
        <i class="fa fa-file-excel-o"></i> Modo Excel
      </button>
      <button type="button"
              class="btn btn-flat js-switch-mode {{ $tipo === 'manual' ? 'btn-primary active' : 'btn-default' }}"
              data-mode="manual">
        <i class="fa fa-hand-pointer-o"></i> Modo Manual
      </button>
    </div>
  </div>

  {{-- Sección de Filtros Compartida --}}
  <div class="unspsc-panel-card">
    <div class="panel-heading">
      <i class="fa fa-filter"></i> Filtros de Productos
    </div>
    <div class="panel-body">
      <div class="row">
        <div class="form-group col-md-3 col-sm-6">
          <label for="filtro_grupo">Grupo</label>
          <select id="filtro_grupo" class="form-control">
            <option value="">-- Todos --</option>
            @foreach($grupos as $grupo)
              <option value="{{ $grupo->GruCodi }}">{{ $grupo->GruNomb }}</option>
            @endforeach
          </select>
        </div>

        <div class="form-group col-md-3 col-sm-6">
          <label for="filtro_familia">Familia</label>
          <select id="filtro_familia" class="form-control">
            <option value="">-- Todas --</option>
          </select>
        </div>

        <div class="form-group col-md-3 col-sm-6">
          <label for="filtro_marca">Marca</label>
          <select id="filtro_marca" class="form-control">
            <option value="">-- Todas --</option>
            @foreach($marcas as $marca)
              <option value="{{ $marca->MarCodi }}">{{ $marca->MarNomb }}</option>
            @endforeach
          </select>
        </div>

        <div class="form-group col-md-3 col-sm-6">
          <label for="filtro_buscar">Buscar</label>
          <div class="input-group">
            <input type="text"
                   id="filtro_buscar"
                   class="form-control"
                   placeholder="Código o nombre...">
            <span class="input-group-btn">
              <button type="button" id="btn_aplicar_filtros" class="btn btn-default btn-flat" title="Buscar">
                <i class="fa fa-search"></i>
              </button>
              <button type="button" id="btn_limpiar_filtros" class="btn btn-default btn-flat" title="Limpiar filtros">
                <i class="fa fa-eraser"></i>
              </button>
            </span>
          </div>
          <span class="unspsc-help-text">
            Separe múltiples términos con <code>|</code> (ej.: <code>MARTILLO|CLAVO|PALA</code>).
          </span>
        </div>
      </div>

      <div class="row">
        <div class="col-md-12">
          <div class="checkbox" style="margin: 0;">
            <label>
              <input type="checkbox"
                     id="filtro_sin_unspsc"
                     value="1"
                     {{ $sinUnspscDefault ? 'checked' : '' }}>
              <strong>Mostrar solo productos sin codigo UNPSC</strong>
            </label>
          </div>
        </div>
      </div>
    </div>
  </div>

  {{-- MODO EXCEL --}}
  <div id="panel_modo_excell" style="{{ $tipo === 'excell' ? '' : 'display:none;' }}">
    <div id="excell_feedback_container">
      @if(session('unspsc_import_success'))
        <div class="alert alert-success alert-dismissible">
          <button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>
          <i class="fa fa-check-circle"></i> {{ session('unspsc_import_success') }}
        </div>
      @endif

      @if(session('unspsc_import_errors'))
        <div class="alert alert-danger alert-dismissible">
          <button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>
          <strong><i class="fa fa-exclamation-triangle"></i> Se encontraron errores en el archivo Excel. No se actualizó ningún producto:</strong>
          <ul class="unspsc-import-errors-list">
            @foreach(session('unspsc_import_errors') as $err)
              <li>{{ $err }}</li>
            @endforeach
          </ul>
        </div>
      @endif
    </div>

    <div class="row">
      {{-- Exportar --}}
      <div class="col-md-5">
        <div class="unspsc-panel-card">
          <div class="panel-heading">
            <i class="fa fa-download"></i> Exportar Plantilla de Productos
          </div>
          <div class="panel-body">
            <p class="text-muted">
              Descarga el listado de productos de la empresa actual aplicando los filtros activos arriba.
              Complete la columna <strong>Código UNSPSC</strong> (texto) y vuelva a subir el archivo.
            </p>
            <a href="{{ route('productos.clasificador_unspsc.exportar') }}"
               id="btn_exportar_excel"
               class="btn btn-success btn-flat">
              <i class="fa fa-file-excel-o"></i> Exportar Excel
            </a>
          </div>
        </div>
      </div>

      {{-- Importar --}}
      <div class="col-md-7">
        <div class="unspsc-panel-card">
          <div class="panel-heading">
            <i class="fa fa-upload"></i> Importar Archivo Excel
          </div>
          <div class="panel-body">
            <form id="form_importar_unspsc"
                  action="{{ route('productos.clasificador_unspsc.importar') }}"
                  method="POST"
                  enctype="multipart/form-data">
              @csrf
              <div class="form-group">
                <label for="archivo_unspsc">Archivo Excel (.xlsx, .xls)</label>
                <input type="file"
                       name="archivo"
                       id="archivo_unspsc"
                       class="form-control"
                       accept=".xlsx,.xls"
                       required>
                <span class="unspsc-help-text">
                  Solo se validarán y actualizarán las filas que tengan dato en la columna <strong>Código UNSPSC</strong>.
                  Si existe algún error en cualquier fila, no se aplicará ningún cambio.
                </span>
              </div>

              <button type="submit" id="btn_importar_excel" class="btn btn-primary btn-flat">
                <i class="fa fa-upload"></i> Importar y Actualizar Productos
              </button>
            </form>
          </div>
        </div>
      </div>
    </div>
  </div>

  {{-- MODO MANUAL --}}
  <div id="panel_modo_manual" style="{{ $tipo === 'manual' ? '' : 'display:none;' }}">
    {{-- Buscador Código UNSPSC (SUNAT) --}}
    <div class="unspsc-panel-card">
      <div class="panel-heading">
        <i class="fa fa-sitemap"></i> Buscar Código UNSPSC (SUNAT)
      </div>
      <div class="panel-body">
        <div class="row">
          <div class="form-group col-md-6">
            <label for="sunat_segmento">1. Segmento</label>
            <select id="sunat_segmento" class="form-control">
              <option value=""></option>
              @foreach($segmentos as $segmento)
                <option value="{{ $segmento->id }}">{{ $segmento->id }} - {{ $segmento->descripcion }}</option>
              @endforeach
            </select>
          </div>

          <div class="form-group col-md-6">
            <label for="sunat_familia">2. Familia</label>
            <select id="sunat_familia" class="form-control">
              <option value=""></option>
            </select>
          </div>
        </div>

        <div class="row">
          <div class="form-group col-md-5" style="margin-bottom: 0;">
            <label for="sunat_clase">3. Clase</label>
            <select id="sunat_clase" class="form-control">
              <option value=""></option>
            </select>
          </div>

          <div class="form-group col-md-7" style="margin-bottom: 0;">
            <div class="sunat-producto-save-wrap">
              <div class="sunat-producto-select-col">
                <label for="sunat_producto">4. Producto</label>
                <select id="sunat_producto" class="form-control">
                  <option value=""></option>
                </select>
              </div>
              <div class="sunat-save-btn-col">
                <button type="button"
                        id="btn_guardar_manual"
                        class="btn btn-primary btn-flat"
                        disabled>
                  <i class="fa fa-save"></i> Guardar
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    {{-- Feedback Manual --}}
    <div id="manual_feedback_container"></div>

    {{-- Tabla de Productos --}}
    <div class="unspsc-panel-card">
      <div class="panel-heading" style="display:flex; justify-content:space-between; align-items:center;">
        <span><i class="fa fa-cubes"></i> Listado de Productos</span>
        <span id="manual_selection_badge" class="label label-default">0 seleccionado(s)</span>
      </div>
      <div class="panel-body">
        <div class="table-responsive">
          <table class="table table-bordered table-striped table-hover sainfo-table" id="tabla_unspsc_manual">
            <thead>
              <tr>
                <th style="width: 36px; text-align: center;">
                  <input type="checkbox" id="check_all_productos" title="Seleccionar / Quitar selección de todos">
                </th>
                <th style="width: 80px;">Id</th>
                <th style="width: 120px;">Codigo</th>
                <th>Grupo</th>
                <th>Familia</th>
                <th>Marca</th>
                <th style="width: 80px;">Unidad</th>
                <th>Nombre Producto</th>
                <th>UNSPSC</th>
              </tr>
            </thead>
            <tbody id="tbody_unspsc_manual">
              <tr>
                <td colspan="9" class="text-center text-muted">Cargando productos...</td>
              </tr>
            </tbody>
          </table>
        </div>

        <div class="unspsc-pagination-bar">
          <div id="manual_pagination_info" class="text-muted"></div>
          <ul class="pagination pagination-sm" id="manual_pagination_links"></ul>
        </div>
      </div>
    </div>
  </div>
@endsection

@section('js')
  <script src="{{ asset('plugins/select2/select2.js') }}"></script>
  <script src="{{ asset(mix('js/mix/helpers.js')) }}"></script>
  <script type="text/javascript">
    $(function () {
      var currentMode = @json($tipo);
      var currentPage = 1;
      var manualLoadedOnce = false;
      var searchDebounceTimer = null;
      var isProgrammaticSunatChange = false;

      var urls = {
        index: @json(route('productos.clasificador_unspsc')),
        familias: @json(route('productos.clasificador_unspsc.familias')),
        productos: @json(route('productos.clasificador_unspsc.productos')),
        exportar: @json(route('productos.clasificador_unspsc.exportar')),
        importar: @json(route('productos.clasificador_unspsc.importar')),
        asignarManual: @json(route('productos.clasificador_unspsc.asignar_manual')),
        sunatFamilias: @json(route('productos.clasificador_unspsc.sunat.familias')),
        sunatClases: @json(route('productos.clasificador_unspsc.sunat.clases')),
        sunatProductos: @json(route('productos.clasificador_unspsc.sunat.productos'))
      };

      function escapeHtml(text) {
        return $('<div>').text(text == null ? '' : String(text)).html();
      }

      function getFilters() {
        return {
          grupo: $('#filtro_grupo').val() || '',
          familia: $('#filtro_familia').val() || '',
          marca: $('#filtro_marca').val() || '',
          buscar: $.trim($('#filtro_buscar').val() || ''),
          sin_unspsc: $('#filtro_sin_unspsc').is(':checked') ? '1' : '0'
        };
      }

      function updateExportLink() {
        var params = $.param(getFilters());
        $('#btn_exportar_excel').attr('href', urls.exportar + '?' + params);
      }

      function switchMode(mode) {
        currentMode = (mode === 'manual') ? 'manual' : 'excell';

        $('.js-switch-mode').each(function () {
          var isTarget = $(this).data('mode') === currentMode;
          $(this)
            .toggleClass('btn-primary active', isTarget)
            .toggleClass('btn-default', !isTarget);
        });

        if (currentMode === 'manual') {
          $('#panel_modo_excell').hide();
          $('#panel_modo_manual').show();
          loadProductosManual(manualLoadedOnce ? currentPage : 1);
          manualLoadedOnce = true;
        } else {
          $('#panel_modo_manual').hide();
          $('#panel_modo_excell').show();
          updateExportLink();
        }

        if (window.history && window.history.replaceState) {
          window.history.replaceState(null, '', urls.index + '?tipo=' + currentMode);
        }
      }

      $('.js-switch-mode').on('click', function () {
        switchMode($(this).data('mode'));
      });

      // ==========================
      // FILTROS COMPARTIDOS
      // ==========================
      $('#filtro_grupo').on('change', function () {
        var grupo = $(this).val() || '';
        var $familia = $('#filtro_familia');

        $familia.html('<option value="">-- Todas --</option>');

        if (!grupo) {
          onFiltersChanged();
          return;
        }

        $.getJSON(urls.familias, { grupo: grupo })
          .done(function (items) {
            $.each(items, function (_, item) {
              $familia.append(
                $('<option>', { value: item.famCodi, text: item.famNomb })
              );
            });
          })
          .always(function () {
            onFiltersChanged();
          });
      });

      $('#filtro_familia, #filtro_marca, #filtro_sin_unspsc').on('change', function () {
        onFiltersChanged();
      });

      $('#filtro_buscar').on('keydown', function (e) {
        if (e.keyCode === 13) {
          e.preventDefault();
          clearTimeout(searchDebounceTimer);
          onFiltersChanged();
        }
      });

      $('#filtro_buscar').on('input', function () {
        clearTimeout(searchDebounceTimer);
        searchDebounceTimer = setTimeout(function () {
          onFiltersChanged();
        }, 400);
      });

      $('#btn_aplicar_filtros').on('click', function () {
        clearTimeout(searchDebounceTimer);
        onFiltersChanged();
      });

      $('#btn_limpiar_filtros').on('click', function () {
        clearTimeout(searchDebounceTimer);
        $('#filtro_grupo').val('');
        $('#filtro_familia').html('<option value="">-- Todas --</option>');
        $('#filtro_marca').val('');
        $('#filtro_buscar').val('');
        $('#filtro_sin_unspsc').prop('checked', {{ $sinUnspscDefault ? 'true' : 'false' }});
        onFiltersChanged();
      });

      function onFiltersChanged() {
        updateExportLink();
        if (currentMode === 'manual') {
          loadProductosManual(1);
        }
      }

      // ==========================
      // MODO EXCEL (IMPORTACIÓN)
      // ==========================
      $('#form_importar_unspsc').on('submit', function (e) {
        e.preventDefault();

        var fileInput = $('#archivo_unspsc')[0];
        if (!fileInput.files || fileInput.files.length === 0) {
          renderExcellFeedback(false, 'Debe seleccionar un archivo Excel para importar.', []);
          return;
        }

        var formData = new FormData(this);
        var $btn = $('#btn_importar_excel');
        var originalHtml = $btn.html();

        $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Procesando...');
        $('#excell_feedback_container').empty();

        $.ajax({
          url: urls.importar,
          type: 'POST',
          data: formData,
          processData: false,
          contentType: false,
          dataType: 'json'
        })
          .done(function (res) {
            renderExcellFeedback(true, res.message || 'Importación completada.', []);
            $('#archivo_unspsc').val('');
            if (typeof notificaciones === 'function') {
              notificaciones(res.message || 'Importación completada.', 'success', 'Acción exitosa');
            }
          })
          .fail(function (xhr) {
            var json = xhr.responseJSON || {};
            var msg = json.message || 'No se pudo procesar el archivo Excel.';
            var errors = $.isArray(json.errors) ? json.errors : [msg];
            renderExcellFeedback(false, msg, errors);
          })
          .always(function () {
            $btn.prop('disabled', false).html(originalHtml);
          });
      });

      function renderExcellFeedback(success, message, errors) {
        var html = '';
        if (success) {
          html =
            '<div class="alert alert-success alert-dismissible">' +
            '<button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>' +
            '<i class="fa fa-check-circle"></i> ' + escapeHtml(message) +
            '</div>';
        } else {
          html =
            '<div class="alert alert-danger alert-dismissible">' +
            '<button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>' +
            '<strong><i class="fa fa-exclamation-triangle"></i> ' + escapeHtml(message) + '</strong>';
          if (errors && errors.length) {
            html += '<ul class="unspsc-import-errors-list">';
            $.each(errors, function (_, err) {
              html += '<li>' + escapeHtml(err) + '</li>';
            });
            html += '</ul>';
          }
          html += '</div>';
        }
        $('#excell_feedback_container').html(html);
      }

      // ==========================
      // MODO MANUAL - SELECT2 SUNAT
      // ==========================
      function setSelect2OptionValue($select, id, text) {
        if (!id) {
          $select.val(null).trigger('change.select2');
          return;
        }
        var strId = String(id);
        var exists = $select.find('option').filter(function () {
          return $(this).val() == strId;
        }).length > 0;

        if (!exists) {
          var opt = new Option(text || strId, strId, true, true);
          $select.append(opt);
        }
        $select.val(strId).trigger('change.select2');
      }

      function clearSelect2($select) {
        $select.val(null).trigger('change.select2');
      }

      function initSunatSelect2() {
        $('#sunat_segmento').select2({
          placeholder: '-- Seleccionar Segmento --',
          allowClear: true
        });

        $('#sunat_familia').select2({
          placeholder: '-- Seleccionar Familia --',
          allowClear: true,
          minimumInputLength: 0,
          ajax: {
            url: urls.sunatFamilias,
            dataType: 'json',
            delay: 250,
            cache: false,
            data: function (params) {
              return {
                q: params.term || '',
                segmento_id: $('#sunat_segmento').val() || ''
              };
            },
            processResults: function (data) {
              return { results: data.results || [] };
            }
          }
        });

        $('#sunat_clase').select2({
          placeholder: '-- Seleccionar Clase --',
          allowClear: true,
          minimumInputLength: 0,
          ajax: {
            url: urls.sunatClases,
            dataType: 'json',
            delay: 250,
            cache: false,
            data: function (params) {
              return {
                q: params.term || '',
                familia_id: $('#sunat_familia').val() || '',
                segmento_id: $('#sunat_segmento').val() || ''
              };
            },
            processResults: function (data) {
              return { results: data.results || [] };
            }
          }
        });

        $('#sunat_producto').select2({
          placeholder: '-- Seleccionar Producto UNSPSC --',
          allowClear: true,
          minimumInputLength: 0,
          ajax: {
            url: urls.sunatProductos,
            dataType: 'json',
            delay: 250,
            cache: false,
            data: function (params) {
              return {
                q: params.term || '',
                clase_id: $('#sunat_clase').val() || '',
                familia_id: $('#sunat_familia').val() || '',
                segmento_id: $('#sunat_segmento').val() || ''
              };
            },
            processResults: function (data) {
              return { results: data.results || [] };
            }
          }
        });

        // Coherencia jerárquica: Segmento cambia o se limpia -> limpiar Familia, Clase, Producto
        $('#sunat_segmento').on('change', function () {
          if (isProgrammaticSunatChange) {
            return;
          }
          isProgrammaticSunatChange = true;
          clearSelect2($('#sunat_familia'));
          clearSelect2($('#sunat_clase'));
          clearSelect2($('#sunat_producto'));
          isProgrammaticSunatChange = false;
        });

        // Familia seleccionada -> autocompletar Segmento, limpiar Clase y Producto
        $('#sunat_familia').on('select2:select', function (e) {
          var data = e.params.data || {};
          isProgrammaticSunatChange = true;
          if (data.segmento_id) {
            setSelect2OptionValue($('#sunat_segmento'), data.segmento_id, data.segmento_text);
          }
          clearSelect2($('#sunat_clase'));
          clearSelect2($('#sunat_producto'));
          isProgrammaticSunatChange = false;
        });

        // Familia limpiada -> limpiar Clase y Producto
        $('#sunat_familia').on('change', function () {
          if (isProgrammaticSunatChange) {
            return;
          }
          if (!$(this).val()) {
            isProgrammaticSunatChange = true;
            clearSelect2($('#sunat_clase'));
            clearSelect2($('#sunat_producto'));
            isProgrammaticSunatChange = false;
          }
        });

        // Clase seleccionada -> autocompletar Segmento y Familia, limpiar Producto
        $('#sunat_clase').on('select2:select', function (e) {
          var data = e.params.data || {};
          isProgrammaticSunatChange = true;
          if (data.segmento_id) {
            setSelect2OptionValue($('#sunat_segmento'), data.segmento_id, data.segmento_text);
          }
          if (data.familia_id) {
            setSelect2OptionValue($('#sunat_familia'), data.familia_id, data.familia_text);
          }
          clearSelect2($('#sunat_producto'));
          isProgrammaticSunatChange = false;
        });

        // Clase limpiada -> limpiar Producto
        $('#sunat_clase').on('change', function () {
          if (isProgrammaticSunatChange) {
            return;
          }
          if (!$(this).val()) {
            isProgrammaticSunatChange = true;
            clearSelect2($('#sunat_producto'));
            isProgrammaticSunatChange = false;
          }
        });

        // Producto seleccionado -> autocompletar Segmento, Familia y Clase
        $('#sunat_producto').on('select2:select', function (e) {
          var data = e.params.data || {};
          isProgrammaticSunatChange = true;
          if (data.segmento_id) {
            setSelect2OptionValue($('#sunat_segmento'), data.segmento_id, data.segmento_text);
          }
          if (data.familia_id) {
            setSelect2OptionValue($('#sunat_familia'), data.familia_id, data.familia_text);
          }
          if (data.clase_id) {
            setSelect2OptionValue($('#sunat_clase'), data.clase_id, data.clase_text);
          }
          isProgrammaticSunatChange = false;
        });
      }

      // ==========================
      // MODO MANUAL - TABLA Y GUARDAR
      // ==========================
      function getSelectedProductIds() {
        var ids = [];
        $('#tbody_unspsc_manual .check-producto:checked').each(function () {
          ids.push($(this).val());
        });
        return ids;
      }

      function updateManualSelectionState() {
        var $all = $('#tbody_unspsc_manual .check-producto');
        var total = $all.length;
        var checked = $all.filter(':checked').length;

        $('#check_all_productos').prop('checked', total > 0 && checked === total);
        $('#btn_guardar_manual').prop('disabled', checked === 0);
        $('#manual_selection_badge')
          .text(checked + ' seleccionado(s)')
          .toggleClass('label-primary', checked > 0)
          .toggleClass('label-default', checked === 0);

        $('#tbody_unspsc_manual tr').each(function () {
          var isRowChecked = $(this).find('.check-producto').is(':checked');
          $(this).toggleClass('unspsc-row-selected', isRowChecked);
        });
      }

      $('#check_all_productos').on('change', function () {
        var checked = $(this).is(':checked');
        $('#tbody_unspsc_manual .check-producto').prop('checked', checked);
        updateManualSelectionState();
      });

      $('#tbody_unspsc_manual').on('change', '.check-producto', function () {
        updateManualSelectionState();
      });

      function loadProductosManual(page) {
        currentPage = page || 1;
        var params = $.extend(getFilters(), { page: currentPage });

        $('#check_all_productos').prop('checked', false);
        $('#btn_guardar_manual').prop('disabled', true);
        $('#tbody_unspsc_manual').html(
          '<tr><td colspan="9" class="text-center text-muted"><i class="fa fa-spinner fa-spin"></i> Cargando productos...</td></tr>'
        );

        $.getJSON(urls.productos, params)
          .done(function (res) {
            // Si tras asignar registros desapareció la página actual, retroceder a la última válida
            if (res.data.length === 0 && res.total > 0 && currentPage > res.last_page) {
              loadProductosManual(res.last_page);
              return;
            }
            renderManualTable(res);
            renderManualPagination(res);
            updateManualSelectionState();
          })
          .fail(function () {
            $('#tbody_unspsc_manual').html(
              '<tr><td colspan="9" class="text-center text-danger">Error al cargar los productos.</td></tr>'
            );
            $('#manual_pagination_info').text('');
            $('#manual_pagination_links').empty();
          });
      }

      function renderManualTable(res) {
        var rows = res.data || [];
        if (rows.length === 0) {
          $('#tbody_unspsc_manual').html(
            '<tr><td colspan="9" class="text-center text-muted">No se encontraron productos con los filtros actuales.</td></tr>'
          );
          return;
        }

        var html = '';
        $.each(rows, function (_, row) {
          var unspscHtml = '<span class="text-muted">-</span>';
          if (row.profoto2) {
            unspscHtml = '<strong>' + escapeHtml(row.profoto2) + '</strong>';
            if (row.unspsc_descripcion) {
              unspscHtml += ' - ' + escapeHtml(row.unspsc_descripcion);
            }
          }

          html +=
            '<tr>' +
            '<td class="text-center"><input type="checkbox" class="check-producto" value="' + escapeHtml(row.ID) + '"></td>' +
            '<td>' + escapeHtml(row.ID) + '</td>' +
            '<td>' + escapeHtml(row.ProCodi) + '</td>' +
            '<td>' + escapeHtml(row.grupo) + '</td>' +
            '<td>' + escapeHtml(row.familia) + '</td>' +
            '<td>' + escapeHtml(row.marca) + '</td>' +
            '<td>' + escapeHtml(row.unidad) + '</td>' +
            '<td>' + escapeHtml(row.ProNomb) + '</td>' +
            '<td>' + unspscHtml + '</td>' +
            '</tr>';
        });

        $('#tbody_unspsc_manual').html(html);
      }

      function renderManualPagination(res) {
        var $info = $('#manual_pagination_info');
        var $links = $('#manual_pagination_links');
        $links.empty();

        if (!res.total) {
          $info.text('Mostrando 0 productos');
          return;
        }

        $info.text('Mostrando ' + res.from + ' a ' + res.to + ' de ' + res.total + ' productos');

        if (res.last_page <= 1) {
          return;
        }

        var current = res.current_page;
        var last = res.last_page;

        function addPageItem(label, page, disabled, active) {
          var cls = [];
          if (disabled) cls.push('disabled');
          if (active) cls.push('active');
          var $li = $('<li>', { 'class': cls.join(' ') });
          var $a = $('<a>', { href: '#', text: label }).data('page', page);
          if (disabled || active) {
            $a.on('click', function (e) { e.preventDefault(); });
          } else {
            $a.on('click', function (e) {
              e.preventDefault();
              loadProductosManual($(this).data('page'));
            });
          }
          $li.append($a);
          $links.append($li);
        }

        addPageItem('«', current - 1, current <= 1, false);

        var start = Math.max(1, current - 2);
        var end = Math.min(last, current + 2);

        if (start > 1) {
          addPageItem('1', 1, false, current === 1);
          if (start > 2) {
            addPageItem('...', current, true, false);
          }
        }

        for (var p = start; p <= end; p++) {
          addPageItem(String(p), p, false, p === current);
        }

        if (end < last) {
          if (end < last - 1) {
            addPageItem('...', current, true, false);
          }
          addPageItem(String(last), last, false, current === last);
        }

        addPageItem('»', current + 1, current >= last, false);
      }

      function renderManualFeedback(success, message) {
        var cls = success ? 'alert-success' : 'alert-danger';
        var icon = success ? 'fa-check-circle' : 'fa-exclamation-triangle';
        var html =
          '<div class="alert ' + cls + ' alert-dismissible">' +
          '<button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>' +
          '<i class="fa ' + icon + '"></i> ' + escapeHtml(message) +
          '</div>';
        $('#manual_feedback_container').html(html);
      }

      $('#btn_guardar_manual').on('click', function () {
        var productoIds = getSelectedProductIds();
        var sunatProductoId = $('#sunat_producto').val() || '';

        if (productoIds.length === 0) {
          renderManualFeedback(false, 'Debe marcar al menos un producto de la tabla.');
          return;
        }

        if (!sunatProductoId) {
          renderManualFeedback(false, 'Debe seleccionar un código UNSPSC en el buscador "4. Producto".');
          if (typeof notificaciones === 'function') {
            notificaciones('Debe seleccionar un Producto SUNAT antes de guardar.', 'warning', 'Atención');
          }
          return;
        }

        var $btn = $(this);
        var originalHtml = $btn.html();
        $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Guardando...');
        $('#manual_feedback_container').empty();

        $.ajax({
          url: urls.asignarManual,
          type: 'POST',
          dataType: 'json',
          data: {
            sunat_producto_id: sunatProductoId,
            producto_ids: productoIds
          }
        })
          .done(function (res) {
            renderManualFeedback(true, res.message || 'Productos actualizados correctamente.');
            if (typeof notificaciones === 'function') {
              notificaciones(res.message || 'Productos actualizados correctamente.', 'success', 'Acción exitosa');
            }
            loadProductosManual(currentPage);
          })
          .fail(function (xhr) {
            var json = xhr.responseJSON || {};
            var msg = json.message || 'Error al guardar el código UNSPSC.';
            renderManualFeedback(false, msg);
            if (typeof notificaciones === 'function') {
              notificaciones(msg, 'error', 'Error');
            }
            updateManualSelectionState();
          })
          .always(function () {
            $btn.html(originalHtml);
            updateManualSelectionState();
          });
      });

      // Inicialización
      initSunatSelect2();
      updateExportLink();
      if (currentMode === 'manual') {
        manualLoadedOnce = true;
        loadProductosManual(1);
      }
    });
  </script>
@endsection
