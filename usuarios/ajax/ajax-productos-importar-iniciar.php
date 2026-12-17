<?php
include('../sesion.php');
include_once RUTA_PROYECTO . '/usuarios/includes/api-ofima-conexion.php';
include_once RUTA_PROYECTO . '/usuarios/includes/productos-importar-helpers.php';

header('Content-Type: application/json; charset=utf-8');
@set_time_limit(120);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	http_response_code(405);
	echo json_encode(['success' => false, 'message' => 'Método no permitido']);
	exit;
}

if (empty($_FILES['planilla']) || !is_uploaded_file($_FILES['planilla']['tmp_name'])) {
	echo json_encode(['success' => false, 'message' => 'Seleccione un archivo Excel (.xlsx)']);
	exit;
}

$archivo = (string) ($_FILES['planilla']['name'] ?? '');
$extension = strtolower(pathinfo($archivo, PATHINFO_EXTENSION));
if ($extension !== 'xlsx') {
	echo json_encode(['success' => false, 'message' => 'Solo se admite Excel (.xlsx)']);
	exit;
}

if ((int) ($_FILES['planilla']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
	echo json_encode(['success' => false, 'message' => 'Error al subir el archivo']);
	exit;
}

require RUTA_PROYECTO . '/librerias/Excel/vendor/autoload.php';
require_once RUTA_PROYECTO . '/usuarios/includes/productos-excel-plantilla.php';
use PhpOffice\PhpSpreadsheet\IOFactory;

$destinoDir = RUTA_PROYECTO . '/usuarios/files/excel/';
if (!is_dir($destinoDir)) {
	@mkdir($destinoDir, 0775, true);
}
$nombreArchivo = $destinoDir . uniqid('importado_', true) . '.xlsx';

if (!move_uploaded_file($_FILES['planilla']['tmp_name'], $nombreArchivo)) {
	echo json_encode(['success' => false, 'message' => 'No se pudo guardar el archivo temporal']);
	exit;
}

try {
	$documento = IOFactory::load($nombreArchivo);
	$errorPlantilla = productosExcelValidarPlantilla($documento);
	if ($errorPlantilla !== null) {
		@unlink($nombreArchivo);
		echo json_encode(['success' => false, 'message' => $errorPlantilla]);
		exit;
	}
	$hoja = productosExcelHojaProductos($documento);
	if (!$hoja) {
		@unlink($nombreArchivo);
		echo json_encode(['success' => false, 'message' => 'El archivo no es la plantilla de productos.']);
		exit;
	}
	$numFilas = (int) $hoja->getHighestDataRow();
	if ($numFilas < 2) {
		@unlink($nombreArchivo);
		echo json_encode(['success' => false, 'message' => 'El Excel no tiene filas de datos']);
		exit;
	}

	$filas = [];
	$vacias = 0;
	for ($f = 2; $f <= $numFilas; $f++) {
		if (!productosImportFilaTieneDatos($hoja, $f)) {
			$vacias++;
			continue;
		}
		$filas[] = productosImportLeerFilaHoja($hoja, $f);
	}
} catch (Throwable $e) {
	@unlink($nombreArchivo);
	echo json_encode(['success' => false, 'message' => 'No se pudo leer el Excel: ' . $e->getMessage()]);
	exit;
}

@unlink($nombreArchivo);

if (!$filas) {
	echo json_encode(['success' => false, 'message' => 'No se encontraron filas con datos para importar']);
	exit;
}

$jobId = 'imp_' . date('YmdHis') . '_' . bin2hex(random_bytes(4));
$job = [
	'job_id' => $jobId,
	'user_id' => (int) ($_SESSION['id'] ?? 0),
	'empresa_id' => (int) $idEmpresa,
	'ofima_activa' => ofimaIntegracionActiva($conexionBdPrincipal, (int) $idEmpresa) ? 1 : 0,
	'estado' => 'pending',
	'total' => count($filas),
	'procesados' => 0,
	'filas_vacias' => $vacias,
	'filas_excel' => $numFilas,
	'inicio' => time(),
	'ms_por_fila' => 0,
	'filas' => $filas,
	'resultado' => productosImportResultadoVacio(),
];

if (!productosImportGuardarJob($jobId, $job)) {
	echo json_encode(['success' => false, 'message' => 'No se pudo crear el trabajo de importación']);
	exit;
}

echo json_encode([
	'success' => true,
	'job_id' => $jobId,
	'total' => (int) $job['total'],
	'ofima_activa' => (int) $job['ofima_activa'],
	'message' => 'Archivo cargado. Iniciando procesamiento…',
], JSON_UNESCAPED_UNICODE);
