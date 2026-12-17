<?php
/**
 * Contrato de la plantilla Excel de productos: encabezados, hojas de catálogo,
 * listas desplegables y validación del archivo que se importa.
 */

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

function productosExcelHojaProductosNombre(): string
{
	return 'Productos';
}

/**
 * @return array<string, string>
 */
function productosExcelEncabezadosProductos(): array
{
	return [
		'A' => 'Nº',
		'B' => 'Código *',
		'C' => 'Nombre *',
		'D' => 'Cod. Ofima Línea *',
		'E' => 'Cod. Ofima Sublínea *',
		'F' => 'Cod. Ofima Clasificación 1 *',
		'G' => 'Cod. Ofima Grupo *',
		'H' => "Existencias\n(solo lectura)",
		'I' => 'Costo (USD)',
		'J' => "Precio Lista USD \n(solo lectura)",
		'K' => 'Costo (COP)',
		'L' => 'Utilidad (%)',
		'M' => 'Dcto. Max. (%)',
		'N' => 'Precio Lista COP *',
		'O' => 'Utilidad Dealer (%)',
		'P' => "Precio Dealer \n(solo lectura)",
		'Q' => "Descuento Web (%)\n(sobre precio lista, solo CRM)",
		'R' => "Precio Web + IVA\n(solo lectura)",
		'S' => 'Materiales',
		'T' => 'Facturas',
		'U' => 'P. Fábrica (USD)',
		'V' => 'Fletes (USD)',
		'W' => 'Aduana (USD)',
		'X' => 'Precio predetermindo',
		'Y' => "Integrar Ofima *\n(SI/NO)",
		'Z' => "Habilitado *\n(SI/NO)",
	];
}

/**
 * Hojas de catálogo que la plantilla debe traer.
 *
 * @return array<string, string> título de hoja => etiqueta
 */
function productosExcelHojasCatalogo(): array
{
	return [
		'Lineas' => 'Línea',
		'Sublineas' => 'Sublínea',
		'Clasificacion' => 'Clasificación 1',
		'Grupos' => 'Grupo',
	];
}

function productosExcelNormalizarEncabezado($valor): string
{
	$texto = str_replace(["\r\n", "\r", "\n"], ' ', (string) $valor);
	$texto = preg_replace('/\s+/u', ' ', $texto);
	return trim((string) $texto);
}

function productosExcelValorLista(string $codigo, string $nombre): string
{
	$codigo = trim($codigo);
	$nombre = trim($nombre);
	if ($codigo === '') {
		return '';
	}
	if ($nombre === '') {
		return $codigo;
	}
	return $codigo . ' | ' . $nombre;
}

function productosExcelHojaProductos(Spreadsheet $libro): ?Worksheet
{
	$hoja = $libro->getSheetByName(productosExcelHojaProductosNombre());
	return $hoja instanceof Worksheet ? $hoja : null;
}

/**
 * @return string|null Mensaje de error, o null si el libro es la plantilla.
 */
function productosExcelValidarPlantilla(Spreadsheet $libro): ?string
{
	$hoja = productosExcelHojaProductos($libro);
	if (!$hoja) {
		return 'El archivo no es la plantilla de productos. Debe tener la hoja Productos. Descargue de nuevo el Excel desde Exportar.';
	}

	foreach (productosExcelEncabezadosProductos() as $col => $esperado) {
		$actual = productosExcelNormalizarEncabezado($hoja->getCell($col . '1')->getValue());
		$norma = productosExcelNormalizarEncabezado($esperado);
		if ($actual !== $norma) {
			return 'El archivo no tiene el formato de la plantilla de productos (columna ' . $col . '). Descargue de nuevo el Excel desde Exportar y no cambie los encabezados.';
		}
	}

	foreach (productosExcelHojasCatalogo() as $titulo => $etiqueta) {
		$catalogo = $libro->getSheetByName($titulo);
		if (!$catalogo) {
			return 'El archivo no es la plantilla de productos: falta la hoja ' . $titulo . ' (' . $etiqueta . '). Descargue de nuevo el Excel desde Exportar.';
		}
		if (productosExcelNormalizarEncabezado($catalogo->getCell('A1')->getValue()) !== 'Cod. Ofima'
			|| productosExcelNormalizarEncabezado($catalogo->getCell('B1')->getValue()) !== 'Nombre') {
			return 'La hoja ' . $titulo . ' no tiene el formato de la plantilla. Descargue de nuevo el Excel desde Exportar.';
		}
	}

	$listas = $libro->getSheetByName('Listas');
	if (!$listas
		|| productosExcelNormalizarEncabezado($listas->getCell('A1')->getValue()) !== 'SI/NO'
		|| productosExcelNormalizarEncabezado($listas->getCell('A2')->getValue()) !== 'SI'
		|| productosExcelNormalizarEncabezado($listas->getCell('A3')->getValue()) !== 'NO') {
		return 'El archivo no es la plantilla de productos: falta la hoja Listas. Descargue de nuevo el Excel desde Exportar.';
	}

	return null;
}

/**
 * Agrega hojas de catálogo, listas desplegables y deja activa la hoja Productos.
 */
function productosExcelCompletarPlantilla(Spreadsheet $libro, mysqli $conexion, int $idEmpresa, int $ultimaFilaDatos): void
{
	$hojaProductos = $libro->getSheetByName(productosExcelHojaProductosNombre());
	if (!$hojaProductos) {
		$hojaProductos = $libro->getActiveSheet();
		$hojaProductos->setTitle(productosExcelHojaProductosNombre());
	}

	$catalogos = [
		'Lineas' => productosExcelLeerCategorias($conexion, $idEmpresa, 1),
		'Sublineas' => productosExcelLeerCategorias($conexion, $idEmpresa, 2),
		'Clasificacion' => productosExcelLeerCategorias($conexion, $idEmpresa, 3),
		'Grupos' => productosExcelLeerGrupos($conexion, $idEmpresa),
	];

	$rangosLista = [];
	foreach ($catalogos as $titulo => $filas) {
		$rangosLista[$titulo] = productosExcelEscribirHojaCatalogo($libro, $titulo, $filas);
	}
	productosExcelEscribirHojaListas($libro);

	$filaHasta = max($ultimaFilaDatos, 2) + 300;
	if ($filaHasta > 8000) {
		$filaHasta = 8000;
	}

	productosExcelAplicarListaColumna($hojaProductos, 'D', $filaHasta, $rangosLista['Lineas'], 'Seleccione la línea', 'Elija un código de la hoja Lineas.');
	productosExcelAplicarListaColumna($hojaProductos, 'E', $filaHasta, $rangosLista['Sublineas'], 'Seleccione la sublínea', 'Elija un código de la hoja Sublineas.');
	productosExcelAplicarListaColumna($hojaProductos, 'F', $filaHasta, $rangosLista['Clasificacion'], 'Seleccione la clasificación', 'Elija un código de la hoja Clasificacion.');
	productosExcelAplicarListaColumna($hojaProductos, 'G', $filaHasta, $rangosLista['Grupos'], 'Seleccione el grupo', 'Elija un código de la hoja Grupos.');
	productosExcelAplicarListaColumna($hojaProductos, 'Y', $filaHasta, 'Listas!$A$2:$A$3', 'Integrar Ofima', 'Use SI o NO.');
	productosExcelAplicarListaColumna($hojaProductos, 'Z', $filaHasta, 'Listas!$A$2:$A$3', 'Habilitado', 'Use SI o NO.');

	$libro->setActiveSheetIndex($libro->getIndex($hojaProductos));
}

/**
 * @return list<array{codigo:string,nombre:string,habilitado:int}>
 */
function productosExcelLeerCategorias(mysqli $conexion, int $idEmpresa, int $grupo): array
{
	$grupo = (int) $grupo;
	$idEmpresa = (int) $idEmpresa;
	$res = $conexion->query(
		"SELECT catp_cod_grupo, catp_nombre, catp_habilitada
		FROM productos_categorias
		WHERE catp_grupo = {$grupo} AND catp_id_empresa = {$idEmpresa}
		ORDER BY catp_habilitada DESC, catp_nombre ASC"
	);
	$filas = [];
	while ($res && ($fila = $res->fetch_assoc())) {
		$filas[] = [
			'codigo' => trim((string) ($fila['catp_cod_grupo'] ?? '')),
			'nombre' => trim((string) ($fila['catp_nombre'] ?? '')),
			'habilitado' => ((int) ($fila['catp_habilitada'] ?? 0) === 1) ? 1 : 0,
		];
	}
	return $filas;
}

/**
 * @return list<array{codigo:string,nombre:string,habilitado:int}>
 */
function productosExcelLeerGrupos(mysqli $conexion, int $idEmpresa): array
{
	$idEmpresa = (int) $idEmpresa;
	$res = $conexion->query(
		"SELECT mar_cod_ofima, mar_nombre, mar_habilitada
		FROM marcas
		WHERE mar_id_empresa = {$idEmpresa}
		ORDER BY mar_habilitada DESC, mar_nombre ASC"
	);
	$filas = [];
	while ($res && ($fila = $res->fetch_assoc())) {
		$filas[] = [
			'codigo' => trim((string) ($fila['mar_cod_ofima'] ?? '')),
			'nombre' => trim((string) ($fila['mar_nombre'] ?? '')),
			'habilitado' => ((int) ($fila['mar_habilitada'] ?? 0) === 1) ? 1 : 0,
		];
	}
	return $filas;
}

/**
 * @param list<array{codigo:string,nombre:string,habilitado:int}> $filas
 * @return string|null Rango de la lista desplegable, o null si no hay códigos habilitados.
 */
function productosExcelEscribirHojaCatalogo(Spreadsheet $libro, string $titulo, array $filas): ?string
{
	$existente = $libro->getSheetByName($titulo);
	if ($existente) {
		$libro->removeSheetByIndex($libro->getIndex($existente));
	}
	$hoja = $libro->createSheet();
	$hoja->setTitle($titulo);
	$hoja->setCellValue('A1', 'Cod. Ofima');
	$hoja->setCellValue('B1', 'Nombre');
	$hoja->setCellValue('C1', 'Habilitado');
	$hoja->setCellValue('E1', 'Lista');
	$hoja->getStyle('A1:C1')->getFont()->setBold(true)->getColor()->setARGB(Color::COLOR_DARKBLUE);
	$hoja->getStyle('A1:C1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFE8EEF7');
	$hoja->getColumnDimension('A')->setWidth(16);
	$hoja->getColumnDimension('B')->setWidth(36);
	$hoja->getColumnDimension('C')->setWidth(14);
	$hoja->getColumnDimension('E')->setVisible(false);
	$hoja->freezePane('A2');
	$hoja->getStyle('A')->getNumberFormat()->setFormatCode('@');

	$fila = 2;
	$filaLista = 2;
	foreach ($filas as $item) {
		$hoja->setCellValueExplicit('A' . $fila, $item['codigo'], DataType::TYPE_STRING);
		$hoja->setCellValue('B' . $fila, $item['nombre']);
		$hoja->setCellValue('C' . $fila, $item['habilitado'] === 1 ? 'SI' : 'NO');
		if ($item['habilitado'] !== 1) {
			$hoja->getStyle('A' . $fila . ':C' . $fila)->getFont()->getColor()->setARGB('FF6B7280');
		}
		if ($item['codigo'] !== '') {
			$hoja->setCellValueExplicit(
				'E' . $filaLista,
				productosExcelValorLista($item['codigo'], $item['nombre']),
				DataType::TYPE_STRING
			);
			$filaLista++;
		}
		$fila++;
	}

	if ($fila === 2) {
		$hoja->setCellValue('B2', 'No hay registros para esta empresa.');
	}

	$hoja->getStyle('A1:C' . max(1, $fila - 1))->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

	if ($filaLista === 2) {
		return null;
	}
	return $titulo . '!$E$2:$E$' . ($filaLista - 1);
}

function productosExcelEscribirHojaListas(Spreadsheet $libro): void
{
	$existente = $libro->getSheetByName('Listas');
	if ($existente) {
		$libro->removeSheetByIndex($libro->getIndex($existente));
	}
	$hoja = $libro->createSheet();
	$hoja->setTitle('Listas');
	$hoja->setCellValue('A1', 'SI/NO');
	$hoja->setCellValue('A2', 'SI');
	$hoja->setCellValue('A3', 'NO');
	$hoja->getStyle('A1')->getFont()->setBold(true);
	$hoja->getColumnDimension('A')->setWidth(12);
	$hoja->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
}

function productosExcelAplicarListaColumna(
	Worksheet $hoja,
	string $columna,
	int $filaHasta,
	?string $rangoLista,
	string $titulo,
	string $mensaje
): void {
	if ($rangoLista === null || $filaHasta < 2) {
		return;
	}
	$rangoCeldas = $columna . '2:' . $columna . $filaHasta;
	$validacion = $hoja->getCell($columna . '2')->getDataValidation();
	$validacion->setType(DataValidation::TYPE_LIST);
	$validacion->setErrorStyle(DataValidation::STYLE_STOP);
	$validacion->setAllowBlank(true);
	$validacion->setShowDropDown(true);
	$validacion->setShowInputMessage(true);
	$validacion->setShowErrorMessage(true);
	$validacion->setErrorTitle($titulo);
	$validacion->setError($mensaje . ' No escriba un valor fuera de la lista.');
	$validacion->setPromptTitle($titulo);
	$validacion->setPrompt($mensaje);
	$validacion->setFormula1('=' . $rangoLista);
	$validacion->setSqref($rangoCeldas);
	$hoja->setDataValidation($rangoCeldas, $validacion);
}
