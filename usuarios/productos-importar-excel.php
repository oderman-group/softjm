<?php
include("sesion.php");
include_once RUTA_PROYECTO . "/usuarios/class/Producto.php";
include_once RUTA_PROYECTO . "/usuarios/includes/api-ofima-conexion.php";
include_once RUTA_PROYECTO . "/usuarios/includes/productos-importar-helpers.php";

$idPagina = 207;
include("includes/verificar-paginas.php");

require '../librerias/Excel/vendor/autoload.php';
require_once RUTA_PROYECTO . '/usuarios/includes/productos-excel-plantilla.php';
use PhpOffice\PhpSpreadsheet\IOFactory;

@set_time_limit(0);

$temName = $_FILES['planilla']['tmp_name'];
$archivo = $_FILES['planilla']['name'];
$destino = "files/excel/";
$explode = explode(".", $archivo);
$extension = end($explode);
$fullArchivo = uniqid('importado_') . "." . $extension;
$nombreArchivo = $destino . $fullArchivo;
$idEmpresaImport = (int) $idEmpresa;
$ofimaActiva = ofimaIntegracionActiva($conexionBdPrincipal, $idEmpresaImport);

$itemProducto = static function (array $row, int $fila = 0, int $id = 0): array {
	return [
		'id' => $id > 0 ? $id : (int) ($row['prod_id'] ?? 0),
		'referencia' => (string) ($row['prod_referencia'] ?? ''),
		'nombre' => (string) ($row['prod_nombre'] ?? ''),
		'fila' => $fila,
	];
};

if ($extension == 'xlsx') {

	if ($_FILES['planilla']['error'] != UPLOAD_ERR_OK) {
		$message = 'Ha ocurrido un error al subir el archivo: ' . $_FILES['planilla']['error'];
		echo '<script type="text/javascript">window.location.href="productos-importar.php?error=3&message=' . rawurlencode($message) . '";</script>';
		exit();
	}

	if (move_uploaded_file($temName, $nombreArchivo)) {

		if ($_FILES['planilla']['error'] === UPLOAD_ERR_OK) {

			$documento = IOFactory::load($nombreArchivo);
			$errorPlantilla = productosExcelValidarPlantilla($documento);
			if ($errorPlantilla !== null) {
				if (file_exists($nombreArchivo)) {
					unlink($nombreArchivo);
				}
				echo '<script type="text/javascript">window.location.href="productos-importar.php?error=3&message=' . rawurlencode($errorPlantilla) . '";</script>';
				exit();
			}
			$hojaActual = productosExcelHojaProductos($documento);
			$numFilas = (int) $hojaActual->getHighestDataRow();
			if ($numFilas < 2) {
				$numFilas = 1;
			}

			$f = 2;
			$codigosVistos = [];
			$resultadoImport = productosImportResultadoVacio();
			$filasVaciasOmitidas = 0;
			$filasConDatos = 0;

			$importInicioTs = time();
			while ($f <= $numFilas) {
				if (!productosImportFilaTieneDatos($hojaActual, $f)) {
					$filasVaciasOmitidas++;
					$f++;
					continue;
				}
				$filasConDatos++;

				$arrayIndividual = productosImportLeerFilaHoja($hojaActual, $f);
				$detalleBase = $itemProducto($arrayIndividual, $f);

				if (productosImportMarcarCodigo($codigosVistos, (string) $arrayIndividual['prod_referencia'])) {
					productosImportAcumularResultado($resultadoImport, [
						'ok' => true,
						'tipo' => 'duplicado',
						'detalle' => $detalleBase + ['mensaje' => 'Código repetido en el archivo. No se actualizó.'],
					]);
					$f++;
					continue;
				}

				$proc = productosImportProcesarFila(
					$conexionBdPrincipal,
					$idEmpresaImport,
					$ofimaActiva,
					$arrayIndividual,
					(int) ($_SESSION['id'] ?? 0)
				);
				productosImportAcumularResultado($resultadoImport, $proc);

				$f++;
			}

			$_SESSION['import_productos_resultado'] = [
				'fecha' => date('Y-m-d H:i:s'),
				'duracion_segundos' => max(0, time() - (int) ($importInicioTs ?? time())),
				'ofima_activa' => $ofimaActiva ? 1 : 0,
				'filas_excel' => $numFilas,
				'filas_con_datos' => $filasConDatos,
				'filas_vacias' => $filasVaciasOmitidas,
				'creados' => $resultadoImport['creados'],
				'actualizados' => $resultadoImport['actualizados'],
				'sin_cambios' => $resultadoImport['sin_cambios'],
				'duplicados' => $resultadoImport['duplicados'],
				'invalidos' => $resultadoImport['invalidos'],
				'alertas_clasificacion' => $resultadoImport['alertas_clasificacion'],
				'cms_actualizados' => $resultadoImport['cms_actualizados'],
				'cms_errores' => $resultadoImport['cms_errores'],
				'ofima_creados' => $resultadoImport['ofima_creados'],
				'ofima_actualizados' => $resultadoImport['ofima_actualizados'],
				'ofima_errores' => $resultadoImport['ofima_errores'],
				'ofima_omitidos' => $resultadoImport['ofima_omitidos'],
			];

			if (file_exists($nombreArchivo)) {
				unlink($nombreArchivo);
			}

			echo '<script type="text/javascript">window.location.href="productos-importar.php?import=ok";</script>';
			exit();

		} else {
			switch ($_FILES['planilla']['error']) {
				case UPLOAD_ERR_INI_SIZE:
					$message = "El fichero subido excede la directiva upload_max_filesize de php.ini.";
					break;
				case UPLOAD_ERR_FORM_SIZE:
					$message = "El fichero subido excede la directiva MAX_FILE_SIZE especificada en el formulario HTML.";
					break;
				case UPLOAD_ERR_PARTIAL:
					$message = "El fichero fue sólo parcialmente subido.";
					break;
				case UPLOAD_ERR_NO_FILE:
					$message = "No se subió ningún fichero.";
					break;
				case UPLOAD_ERR_NO_TMP_DIR:
					$message = "Falta la carpeta temporal.";
					break;
				case UPLOAD_ERR_CANT_WRITE:
					$message = "No se pudo escribir el fichero en el disco.";
					break;
				case UPLOAD_ERR_EXTENSION:
					$message = "Una extensión de PHP detuvo la subida de ficheros.";
					break;
				default:
					$message = "Error al subir el archivo.";
					break;
			}
			echo '<script type="text/javascript">window.location.href="productos-importar.php?error=3&message=' . rawurlencode($message) . '";</script>';
			exit();
		}
	} else {
		$message = 'El archivo enviado es invalido. Por favor vuelva a intentarlo: ' . $_FILES['planilla']['error'];
		echo '<script type="text/javascript">window.location.href="productos-importar.php?error=3&message=' . rawurlencode($message) . '";</script>';
		exit();
	}
} else {
	$message = "Este archivo no es admitido, por favor verifique que el archivo a importar sea un excel (.xlsx)";
	echo '<script type="text/javascript">window.location.href="productos-importar.php?error=3&message=' . rawurlencode($message) . '";</script>';
	exit();
}
