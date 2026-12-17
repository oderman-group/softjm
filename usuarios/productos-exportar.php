<?php
session_start();
require_once($_SERVER['DOCUMENT_ROOT']."/softjm/constantes.php");
require_once(RUTA_PROYECTO."/conexion.php");
require_once(RUTA_PROYECTO."/usuarios/config/config.php");
require_once(RUTA_PROYECTO."/usuarios/includes/funciones-para-el-sistema.php");

date_default_timezone_set("America/Bogota");//Zona horaria
@set_time_limit(0);

require '../librerias/Excel/vendor/autoload.php';
require_once RUTA_PROYECTO . '/usuarios/includes/productos-excel-plantilla.php';
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Color;

$idEmpresaExport = (int) ($_SESSION['dataAdicional']['id_empresa'] ?? 0);
include RUTA_PROYECTO . '/usuarios/includes/productos-export-filtros.php';
$filtro = $filtroProductosExport;

$excel= new Spreadsheet();
$hojaActiva= $excel->getActiveSheet();
$hojaActiva->setTitle("Productos");

$hojaActiva->getStyle('A1:Z1')->getFont()->setBold(true)->getColor()->setARGB(Color::COLOR_DARKBLUE);
$hojaActiva->getStyle('A1:Z1')->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);

// Sin columna ID: la clave de negocio es el Código (prod_referencia).
$anchos = [
	'A' => 5, 'B' => 18, 'C' => 24,
	'D' => 28, 'E' => 28, 'F' => 32, 'G' => 28,
	'H' => 20, 'I' => 20, 'J' => 20, 'K' => 20, 'L' => 20, 'M' => 20,
	'N' => 20, 'O' => 20, 'P' => 20, 'Q' => 20, 'R' => 20, 'S' => 20,
	'T' => 20, 'U' => 20, 'V' => 20, 'W' => 20, 'X' => 20, 'Y' => 16, 'Z' => 14,
];
foreach (productosExcelEncabezadosProductos() as $col => $titulo) {
	$hojaActiva->getColumnDimension($col)->setWidth($anchos[$col] ?? 20);
	$hojaActiva->setCellValue($col . '1', $titulo);
}

// Encabezados obligatorios en rojo (códigos de línea/sublínea/clasificación/grupo también)
foreach (['B1', 'C1', 'D1', 'E1', 'F1', 'G1', 'N1', 'Y1', 'Z1'] as $celdaObligatoria) {
	$hojaActiva->getStyle($celdaObligatoria)->getFont()->setBold(true)->getColor()->setARGB(Color::COLOR_RED);
}

$hojaActiva->getRowDimension(1)->setRowHeight(36);
$hojaActiva->freezePane('A2');

$i=2;
$pdt = array("NO","SI");

try {
    $consulta = mysqli_query($conexionBdPrincipal,"SELECT *, " . Producto::sqlSumaExistenciasHabilitadas('productos.prod_id') . " AS prod_existencias FROM productos 
    LEFT JOIN productos_categorias ON catp_id=prod_categoria 
    LEFT JOIN (
                SELECT catp_id AS G1ID, catp_nombre AS G1NAME, catp_cod_grupo AS G1COD FROM productos_categorias
    ) grupo1 ON G1ID=prod_grupo1
    LEFT JOIN (
                SELECT catp_id AS G3ID, catp_nombre AS G3NAME, catp_cod_grupo AS G3COD FROM productos_categorias
    ) grupo3 ON G3ID=prod_grupo3
    LEFT JOIN marcas ON mar_id=prod_marca
    WHERE prod_id=prod_id $filtro
    ");

} catch (Exception $e) {
    echo 'Excepción capturada: ',  $e->getMessage(), "\n";
    exit();
}

while ($res = mysqli_fetch_array($consulta)) {
	
	$dctoWeb=0;
	if(!empty($res['prod_descuento_web'])){
		$dctoWeb = $res['prod_descuento_web']/100;
	}

	$precioWeb=0;
	// Igual que el listado: (precio lista - descuento web) + IVA
	if(!empty($res['prod_precio'])){
		$precioWebSinIva = $res['prod_precio'] - ($res['prod_precio']*$dctoWeb);
		$precioWeb = $precioWebSinIva + ($precioWebSinIva * (PRODUCTOS_IVA_PORCENTAJE / 100));
	}

	$precioListaUSD=0;
	if(!empty($res['prod_utilidad']) && !empty($res['prod_costo_dolar'])){
		$precioListaUSD = productosPrecioListaUSD($res['prod_utilidad'], $res['prod_costo_dolar']);
	}

    $dctoDealer = 0;
	if(!empty($res['prod_descuento2'])){
		$dctoDealer = $res['prod_descuento2']/100;
	}

    $precioDealer = 0;
	// Igual que el listado: precio lista - descuento dealer
	if(!empty($res['prod_precio'])){
		$precioDealer = $res['prod_precio'] - ($res['prod_precio'] * $dctoDealer);
	}

	$datosReg = mysqli_fetch_array(mysqli_query($conexionBdPrincipal,"
	SELECT
	(SELECT count(ppmt_id) FROM productos_materiales WHERE ppmt_producto='".$res['prod_id']."'),
	(SELECT count(fpp_id) FROM facturacion_productos WHERE fpp_producto='".$res['prod_id']."')
	"));

	$habilitado = ((int) ($res['prod_habilitado'] ?? 1) === 1) ? 1 : 0;
	$integrarOfima = ((int) ($res['prod_integrado_ofima'] ?? 0) === 1) ? 1 : 0;

    $hojaActiva->setCellValue('A'.$i, ($i-1));
    $hojaActiva->setCellValue('B'.$i, $res['prod_referencia']);
    $hojaActiva->setCellValue('C'.$i, $res['prod_nombre']);

    $hojaActiva->setCellValueExplicit('D'.$i, productosExcelValorLista((string) ($res['G1COD'] ?? ''), (string) ($res['G1NAME'] ?? '')), DataType::TYPE_STRING);
    $hojaActiva->setCellValueExplicit('E'.$i, productosExcelValorLista((string) ($res['catp_cod_grupo'] ?? ''), (string) ($res['catp_nombre'] ?? '')), DataType::TYPE_STRING);
    $hojaActiva->setCellValueExplicit('F'.$i, productosExcelValorLista((string) ($res['G3COD'] ?? ''), (string) ($res['G3NAME'] ?? '')), DataType::TYPE_STRING);
    $hojaActiva->setCellValueExplicit('G'.$i, productosExcelValorLista((string) ($res['mar_cod_ofima'] ?? ''), (string) ($res['mar_nombre'] ?? '')), DataType::TYPE_STRING);
    $hojaActiva->setCellValue('H'.$i, $res['prod_existencias']);

    $hojaActiva->setCellValue('I'.$i, $res['prod_costo_dolar']);
    $hojaActiva->setCellValue('J'.$i, number_format($precioListaUSD,0,",","."));
    $hojaActiva->setCellValue('K'.$i, $res['prod_costo']);
    $hojaActiva->setCellValue('L'.$i, $res['prod_utilidad']);
    $hojaActiva->setCellValue('M'.$i, $res['prod_descuento1']);
    $hojaActiva->setCellValue('N'.$i, $res['prod_precio']);
    $hojaActiva->setCellValue('O'.$i, $res['prod_descuento2']);
    $hojaActiva->setCellValue('P'.$i, $precioDealer);
    $hojaActiva->setCellValue('Q'.$i, $res['prod_descuento_web']);
    $hojaActiva->setCellValue('R'.$i, $precioWeb);

    $hojaActiva->setCellValue('S'.$i, $datosReg[0]);
    $hojaActiva->setCellValue('T'.$i, $datosReg[1]);
    $hojaActiva->setCellValue('U'.$i, $res['prod_precio_fabrica']);
    $hojaActiva->setCellValue('V'.$i, $res['prod_flete']);
    $hojaActiva->setCellValue('W'.$i, $res['prod_aduana']);

    $hojaActiva->setCellValue('X'.$i, $pdt[(int) ($res['prod_precio_predeterminado'] ?? 0)]);
    $hojaActiva->setCellValue('Y'.$i, $pdt[$integrarOfima]);
    $hojaActiva->setCellValue('Z'.$i, $pdt[$habilitado]);

	if ($habilitado !== 1) {
		$hojaActiva->getStyle('A' . $i . ':Z' . $i)->getFill()
			->setFillType(Fill::FILL_SOLID)
			->getStartColor()->setARGB('FFD1D5DB');
		$hojaActiva->getStyle('A' . $i . ':Z' . $i)->getFont()->getColor()->setARGB('FF6B7280');
	}

    $i++;
}

productosExcelCompletarPlantilla($excel, $conexionBdPrincipal, $idEmpresaExport, max(1, $i - 1));

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="productos_'.date("dmYHis").'.xlsx"');
header('Cache-Control: max-age=0');

$writer = IOFactory::createWriter($excel, 'Xlsx');
$writer->save('php://output');
exit();
