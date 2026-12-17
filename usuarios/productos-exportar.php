<?php
session_start();
require_once($_SERVER['DOCUMENT_ROOT']."/softjm/constantes.php");
require_once(RUTA_PROYECTO."/conexion.php");
require_once(RUTA_PROYECTO."/usuarios/config/config.php");
require_once(RUTA_PROYECTO."/usuarios/includes/funciones-para-el-sistema.php");

date_default_timezone_set("America/Bogota");//Zona horaria

require '../librerias/Excel/vendor/autoload.php';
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

$hojaActiva->getStyle('A1:AD1')->getFont()->setBold(true)->getColor()->setARGB(Color::COLOR_DARKBLUE);
$hojaActiva->getStyle('A1:AD1')->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);

// Sin columna ID: la clave de negocio es el Código (prod_referencia).
$hojaActiva->getColumnDimension('A')->setWidth(5);
$hojaActiva->setCellValue('A1', 'Nº');
$hojaActiva->getColumnDimension('B')->setWidth(18);
$hojaActiva->setCellValue('B1', 'Código *');
$hojaActiva->getColumnDimension('C')->setWidth(24);
$hojaActiva->setCellValue('C1', 'Nombre *');

$hojaActiva->getColumnDimension('D')->setWidth(12);
$hojaActiva->setCellValue('D1', 'Cod. Ofima Línea *');
$hojaActiva->getColumnDimension('E')->setWidth(20);
$hojaActiva->setCellValue('E1', 'Línea');
$hojaActiva->getColumnDimension('F')->setWidth(14);
$hojaActiva->setCellValue('F1', 'Cod. Ofima Sublínea *');
$hojaActiva->getColumnDimension('G')->setWidth(20);
$hojaActiva->setCellValue('G1', 'Sublínea');
$hojaActiva->getColumnDimension('H')->setWidth(16);
$hojaActiva->setCellValue('H1', 'Cod. Ofima Clasificación 1 *');
$hojaActiva->getColumnDimension('I')->setWidth(22);
$hojaActiva->setCellValue('I1', 'Clasificación 1');
$hojaActiva->getColumnDimension('J')->setWidth(14);
$hojaActiva->setCellValue('J1', 'Cod. Ofima Grupo *');
$hojaActiva->getColumnDimension('K')->setWidth(20);
$hojaActiva->setCellValue('K1', 'Grupo');

$hojaActiva->getColumnDimension('L')->setWidth(20);
$hojaActiva->setCellValue('L1', 'Existencias'.PHP_EOL.'(solo lectura)');

$hojaActiva->getColumnDimension('M')->setWidth(20);
$hojaActiva->setCellValue('M1', 'Costo (USD)');

$hojaActiva->getColumnDimension('N')->setWidth(20);
$hojaActiva->setCellValue('N1', 'Precio Lista USD '.PHP_EOL.'(solo lectura)');

$hojaActiva->getColumnDimension('O')->setWidth(20);
$hojaActiva->setCellValue('O1', 'Costo (COP)');

$hojaActiva->getColumnDimension('P')->setWidth(20);
$hojaActiva->setCellValue('P1', 'Utilidad (%)');

$hojaActiva->getColumnDimension('Q')->setWidth(20);
$hojaActiva->setCellValue('Q1', 'Dcto. Max. (%)');

$hojaActiva->getColumnDimension('R')->setWidth(20);
$hojaActiva->setCellValue('R1', 'Precio Lista COP *');

$hojaActiva->getColumnDimension('S')->setWidth(20);
$hojaActiva->setCellValue('S1', 'Utilidad Dealer (%)');

$hojaActiva->getColumnDimension('T')->setWidth(20);
$hojaActiva->setCellValue('T1', 'Precio Dealer '.PHP_EOL.'(solo lectura)');

$hojaActiva->getColumnDimension('U')->setWidth(20);
$hojaActiva->setCellValue('U1', 'Descuento Web (%)'.PHP_EOL.'(sobre precio lista, solo CRM)');

$hojaActiva->getColumnDimension('V')->setWidth(20);
$hojaActiva->setCellValue('V1', 'Precio Web + IVA'.PHP_EOL.'(solo lectura)');

$hojaActiva->getColumnDimension('W')->setWidth(20);
$hojaActiva->setCellValue('W1', 'Materiales');

$hojaActiva->getColumnDimension('X')->setWidth(20);
$hojaActiva->setCellValue('X1', 'Facturas');

$hojaActiva->getColumnDimension('Y')->setWidth(20);
$hojaActiva->setCellValue('Y1', 'P. Fábrica (USD)');

$hojaActiva->getColumnDimension('Z')->setWidth(20);
$hojaActiva->setCellValue('Z1', 'Fletes (USD)');

$hojaActiva->getColumnDimension('AA')->setWidth(20);
$hojaActiva->setCellValue('AA1', 'Aduana (USD)');

$hojaActiva->getColumnDimension('AB')->setWidth(20);
$hojaActiva->setCellValue('AB1', 'Precio predetermindo');

$hojaActiva->getColumnDimension('AC')->setWidth(16);
$hojaActiva->setCellValue('AC1', 'Integrar Ofima *'.PHP_EOL.'(SI/NO)');

$hojaActiva->getColumnDimension('AD')->setWidth(14);
$hojaActiva->setCellValue('AD1', 'Habilitado *'.PHP_EOL.'(SI/NO)');

// Encabezados obligatorios en rojo (códigos de línea/sublínea/clasificación/grupo también)
foreach (['B1', 'C1', 'D1', 'F1', 'H1', 'J1', 'R1', 'AC1', 'AD1'] as $celdaObligatoria) {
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

    $hojaActiva->setCellValueExplicit('D'.$i, (string) ($res['G1COD'] ?? ''), DataType::TYPE_STRING);
    $hojaActiva->setCellValue('E'.$i, $res['G1NAME']);
    $hojaActiva->setCellValueExplicit('F'.$i, (string) ($res['catp_cod_grupo'] ?? ''), DataType::TYPE_STRING);
    $hojaActiva->setCellValue('G'.$i, $res['catp_nombre']);
    $hojaActiva->setCellValueExplicit('H'.$i, (string) ($res['G3COD'] ?? ''), DataType::TYPE_STRING);
    $hojaActiva->setCellValue('I'.$i, $res['G3NAME']);
    $hojaActiva->setCellValueExplicit('J'.$i, (string) ($res['mar_cod_ofima'] ?? ''), DataType::TYPE_STRING);
    $hojaActiva->setCellValue('K'.$i, $res['mar_nombre']);
    $hojaActiva->setCellValue('L'.$i, $res['prod_existencias']);

    $hojaActiva->setCellValue('M'.$i, $res['prod_costo_dolar']);
    $hojaActiva->setCellValue('N'.$i, number_format($precioListaUSD,0,",","."));
    $hojaActiva->setCellValue('O'.$i, $res['prod_costo']);
    $hojaActiva->setCellValue('P'.$i, $res['prod_utilidad']);
    $hojaActiva->setCellValue('Q'.$i, $res['prod_descuento1']);
    $hojaActiva->setCellValue('R'.$i, $res['prod_precio']);
    $hojaActiva->setCellValue('S'.$i, $res['prod_descuento2']);
    $hojaActiva->setCellValue('T'.$i, $precioDealer);
    $hojaActiva->setCellValue('U'.$i, $res['prod_descuento_web']);
    $hojaActiva->setCellValue('V'.$i, $precioWeb);

    $hojaActiva->setCellValue('W'.$i, $datosReg[0]);
    $hojaActiva->setCellValue('X'.$i, $datosReg[1]);
    $hojaActiva->setCellValue('Y'.$i, $res['prod_precio_fabrica']);
    $hojaActiva->setCellValue('Z'.$i, $res['prod_flete']);
    $hojaActiva->setCellValue('AA'.$i, $res['prod_aduana']);

    $hojaActiva->setCellValue('AB'.$i, $pdt[(int) ($res['prod_precio_predeterminado'] ?? 0)]);
    $hojaActiva->setCellValue('AC'.$i, $pdt[$integrarOfima]);
    $hojaActiva->setCellValue('AD'.$i, $pdt[$habilitado]);

	if ($habilitado !== 1) {
		$hojaActiva->getStyle('A' . $i . ':AD' . $i)->getFill()
			->setFillType(Fill::FILL_SOLID)
			->getStartColor()->setARGB('FFD1D5DB');
		$hojaActiva->getStyle('A' . $i . ':AD' . $i)->getFont()->getColor()->setARGB('FF6B7280');
	}

    $i++;
}

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="productos_'.date("dmYHis").'.xlsx"');
header('Cache-Control: max-age=0');

$writer = IOFactory::createWriter($excel, 'Xlsx');
$writer->save('php://output');
exit();
