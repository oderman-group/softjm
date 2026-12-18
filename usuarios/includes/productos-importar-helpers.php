<?php
/**
 * Helpers compartidos para importación de productos por Excel (por código).
 */

function productosImportParseSiNo($valor): ?int
{
	$texto = strtoupper(trim((string) $valor));
	$texto = str_replace(['Í', 'É'], ['I', 'E'], $texto);
	if (in_array($texto, ['SI', 'S', '1', 'YES', 'Y'], true)) {
		return 1;
	}
	if (in_array($texto, ['NO', 'N', '0'], true)) {
		return 0;
	}
	return null;
}

function productosImportItemDetalle(array $row, int $fila = 0, int $id = 0): array
{
	return [
		'id' => $id > 0 ? $id : (int) ($row['prod_id'] ?? 0),
		'referencia' => (string) ($row['prod_referencia'] ?? ''),
		'nombre' => (string) ($row['prod_nombre'] ?? ''),
		'fila' => $fila,
	];
}

function productosImportJobsDir(): string
{
	$dir = RUTA_PROYECTO . '/usuarios/files/excel/jobs';
	if (!is_dir($dir)) {
		@mkdir($dir, 0775, true);
	}
	return $dir;
}

function productosImportJobPath(string $jobId): string
{
	$jobId = preg_replace('/[^a-zA-Z0-9_\-]/', '', $jobId);
	return productosImportJobsDir() . '/' . $jobId . '.json';
}

function productosImportLeerJob(string $jobId): ?array
{
	$path = productosImportJobPath($jobId);
	if (!is_file($path)) {
		return null;
	}
	$data = json_decode((string) file_get_contents($path), true);
	return is_array($data) ? $data : null;
}

function productosImportGuardarJob(string $jobId, array $job): bool
{
	$path = productosImportJobPath($jobId);
	$json = json_encode($job, JSON_UNESCAPED_UNICODE);
	return $json !== false && file_put_contents($path, $json, LOCK_EX) !== false;
}

function productosImportCodigoClave(string $referencia): string
{
	return strtoupper(trim($referencia));
}

/**
 * La primera fila de un código se procesa. Devuelve true si esa referencia ya salió en el archivo.
 *
 * @param array<string, true> $vistos
 */
function productosImportMarcarCodigo(array &$vistos, string $referencia): bool
{
	$clave = productosImportCodigoClave($referencia);
	if ($clave === '') {
		return false;
	}
	if (isset($vistos[$clave])) {
		return true;
	}
	$vistos[$clave] = true;
	return false;
}

function productosImportBorrarJob(string $jobId): void
{
	$path = productosImportJobPath($jobId);
	if (is_file($path)) {
		@unlink($path);
	}
}

/**
 * Quita los JSON de importación de este usuario al entrar o recargar la página.
 * El resultado visible ya está en sesión; el archivo solo sirve mientras el lote corre.
 */
function productosImportLimpiarJobsUsuario(int $userId, int $empresaId): void
{
	if ($userId <= 0 || $empresaId <= 0) {
		return;
	}
	$archivos = glob(productosImportJobsDir() . '/imp_*.json') ?: [];
	foreach ($archivos as $path) {
		if (!is_file($path)) {
			continue;
		}
		$data = json_decode((string) file_get_contents($path), true);
		if (!is_array($data)) {
			continue;
		}
		if ((int) ($data['user_id'] ?? 0) !== $userId || (int) ($data['empresa_id'] ?? 0) !== $empresaId) {
			continue;
		}
		@unlink($path);
	}
}

function productosImportIdComparable($valor): string
{
	$texto = trim((string) $valor);
	if ($texto === '' || !is_numeric($texto)) {
		return $texto;
	}
	return (string) (int) round((float) $texto);
}

function productosImportIdGuardar($excel, $actual): string
{
	$nuevo = productosImportIdComparable($excel);
	if ($nuevo === '') {
		return productosImportIdComparable($actual);
	}
	return $nuevo;
}

/**
 * Número del Excel; celda vacía = null (conservar valor actual en CRM).
 */
function productosImportNumeroOpcional($valor): ?float
{
	$texto = trim((string) $valor);
	if ($texto === '' || !is_numeric($texto)) {
		return null;
	}
	return round((float) $texto, 2);
}

/**
 * Descuento web (%) sobre el precio de lista. Vacío = conservar/0. Debe estar entre 0 y 100.
 *
 * @return string|null Mensaje de error o null si es válido.
 */
function productosImportValidarDescuentoWeb($valor): ?string
{
	$texto = trim((string) $valor);
	if ($texto === '') {
		return null;
	}
	if (!is_numeric($texto)) {
		return 'El descuento web debe ser un número (porcentaje sobre el precio de lista).';
	}
	$numero = (float) $texto;
	if ($numero < 0 || $numero > 100) {
		return 'El descuento web debe estar entre 0 y 100 (porcentaje sobre el precio de lista).';
	}
	return null;
}

/**
 * Envía al CMS el precio web + IVA de un producto ya publicado.
 * Mismo comportamiento que al editar precio/descuento web en el listado.
 *
 * @return array{estado:string,detalle:array}
 */
function productosImportSincronizarPrecioWebCms(mysqli $conexion, int $productoId, array $detalle): array
{
	require_once RUTA_PROYECTO . '/usuarios/includes/jm-web-conexion.php';
	require_once RUTA_PROYECTO . '/usuarios/class/JmWebProductosSync.php';

	$stmt = $conexion->prepare(
		'SELECT prod_id, prod_precio, prod_descuento_web FROM productos WHERE prod_id = ? LIMIT 1'
	);
	if (!$stmt) {
		return ['estado' => 'error', 'detalle' => $detalle + ['mensaje' => 'No se pudo leer el producto para el CMS']];
	}
	$stmt->bind_param('i', $productoId);
	$stmt->execute();
	$producto = $stmt->get_result()->fetch_assoc();
	$stmt->close();
	if (!$producto) {
		return ['estado' => 'noop', 'detalle' => $detalle];
	}

	try {
		$jm = obtenerConexionJmWeb();
	} catch (Throwable $e) {
		return [
			'estado' => 'error',
			'detalle' => $detalle + ['mensaje' => 'Sin conexión con el CMS: ' . $e->getMessage()],
		];
	}
	if (!$jm) {
		return [
			'estado' => 'error',
			'detalle' => $detalle + [
				'mensaje' => 'Sin conexión con el CMS: ' . (jmWebUltimoErrorConexion() ?: 'no disponible'),
			],
		];
	}

	try {
		$resultado = JmWebProductosSync::actualizarPrecioWebExistente($jm, $producto);
	} catch (Throwable $e) {
		return ['estado' => 'error', 'detalle' => $detalle + ['mensaje' => $e->getMessage()]];
	}

	if (($resultado['action'] ?? '') === 'noop') {
		return ['estado' => 'noop', 'detalle' => $detalle];
	}
	if (empty($resultado['success'])) {
		return ['estado' => 'error', 'detalle' => $detalle + ['mensaje' => (string) ($resultado['message'] ?? 'No se pudo actualizar el CMS')]];
	}
	return [
		'estado' => 'actualizado',
		'detalle' => $detalle + ['mensaje' => 'Precio web CMS: $' . number_format((float) ($resultado['precio'] ?? 0), 0, ',', '.')],
	];
}

/**
 * Columnas de la plantilla de productos (export/import alineados).
 * Clasificación 1 = prod_grupo3. Descuento web solo afecta CRM (no Ofima).
 *
 * @return array<string, mixed>
 */
function productosImportLeerFilaHoja($hoja, int $f): array
{
	return [
		'fila' => $f,
		'prod_referencia' => trim((string) $hoja->getCell('B' . $f)->getValue()),
		'prod_nombre' => trim((string) $hoja->getCell('C' . $f)->getValue()),
		'prod_grupo1' => $hoja->getCell('D' . $f)->getValue(),
		'prod_categoria' => $hoja->getCell('E' . $f)->getValue(),
		'prod_grupo3' => $hoja->getCell('F' . $f)->getValue(),
		'prod_marca' => $hoja->getCell('G' . $f)->getValue(),
		'prod_costo_dolar' => $hoja->getCell('I' . $f)->getValue(),
		'prod_costo' => $hoja->getCell('K' . $f)->getValue(),
		'prod_utilidad' => $hoja->getCell('L' . $f)->getValue(),
		'prod_descuento1' => $hoja->getCell('M' . $f)->getValue(),
		'prod_precio' => $hoja->getCell('N' . $f)->getValue(),
		'prod_descuento2' => $hoja->getCell('O' . $f)->getValue(),
		'prod_descuento_web' => $hoja->getCell('Q' . $f)->getValue(),
		'prod_precio_fabrica' => $hoja->getCell('U' . $f)->getValue(),
		'prod_flete' => $hoja->getCell('V' . $f)->getValue(),
		'prod_aduana' => $hoja->getCell('W' . $f)->getValue(),
		'integrar_ofima' => $hoja->getCell('Y' . $f)->getValue(),
		'prod_habilitado' => $hoja->getCell('Z' . $f)->getValue(),
	];
}

function productosImportFilaTieneDatos($hoja, int $f): bool
{
	foreach (['B', 'C', 'N', 'Y', 'Z'] as $col) {
		$valor = $hoja->getCell($col . $f)->getValue();
		if ($valor !== null && trim((string) $valor) !== '') {
			return true;
		}
	}
	return false;
}

/**
 * Normaliza el código Ofima leído del Excel (conserva texto; evita 100.0).
 */
function productosImportCodigoOfimaTexto($valor): string
{
	if ($valor === null) {
		return '';
	}
	if (is_int($valor)) {
		return (string) $valor;
	}
	if (is_float($valor)) {
		if (floor($valor) == $valor) {
			return (string) (int) $valor;
		}
		return trim(rtrim(rtrim(sprintf('%.12F', $valor), '0'), '.'));
	}
	$texto = trim((string) $valor);
	// La plantilla guarda "código | nombre" para la lista desplegable.
	$sep = strpos($texto, ' | ');
	if ($sep !== false) {
		$texto = trim(substr($texto, 0, $sep));
	}
	return $texto;
}

/**
 * Busca categoría por código Ofima (catp_cod_grupo) y grupo esperado.
 *
 * @return array{existe:bool,habilitada:bool,nombre:string,id:int,codigo:string}
 */
function productosImportBuscarCategoriaPorCodigoOfima(
	mysqli $conexion,
	int $idEmpresa,
	string $codigo,
	int $grupoEsperado
): array {
	static $cache = [];
	$codigo = productosImportCodigoOfimaTexto($codigo);
	$clave = $idEmpresa . ':cc:' . $grupoEsperado . ':' . $codigo;
	if (isset($cache[$clave])) {
		return $cache[$clave];
	}
	$vacio = ['existe' => false, 'habilitada' => false, 'nombre' => '', 'id' => 0, 'codigo' => $codigo];
	if ($codigo === '' || $codigo === '0') {
		return $cache[$clave] = $vacio;
	}
	$stmt = $conexion->prepare(
		'SELECT catp_id, catp_nombre, catp_habilitada, catp_cod_grupo
		 FROM productos_categorias
		 WHERE catp_cod_grupo = ? AND catp_grupo = ? AND catp_id_empresa = ?
		 LIMIT 1'
	);
	if (!$stmt) {
		return $cache[$clave] = $vacio;
	}
	$stmt->bind_param('sii', $codigo, $grupoEsperado, $idEmpresa);
	$stmt->execute();
	$res = $stmt->get_result();
	$fila = $res ? $res->fetch_assoc() : null;
	$stmt->close();
	if (!$fila) {
		return $cache[$clave] = $vacio;
	}
	return $cache[$clave] = [
		'existe' => true,
		'habilitada' => !isset($fila['catp_habilitada']) || (int) $fila['catp_habilitada'] === 1,
		'nombre' => (string) ($fila['catp_nombre'] ?? ''),
		'id' => (int) ($fila['catp_id'] ?? 0),
		'codigo' => (string) ($fila['catp_cod_grupo'] ?? $codigo),
	];
}

/**
 * Busca marca/grupo por código Ofima (mar_cod_ofima).
 *
 * @return array{existe:bool,habilitada:bool,nombre:string,id:int,codigo:string}
 */
function productosImportBuscarMarcaPorCodigoOfima(mysqli $conexion, int $idEmpresa, string $codigo): array
{
	static $cache = [];
	$codigo = productosImportCodigoOfimaTexto($codigo);
	$clave = $idEmpresa . ':mc:' . $codigo;
	if (isset($cache[$clave])) {
		return $cache[$clave];
	}
	$vacio = ['existe' => false, 'habilitada' => false, 'nombre' => '', 'id' => 0, 'codigo' => $codigo];
	if ($codigo === '' || $codigo === '0') {
		return $cache[$clave] = $vacio;
	}
	$stmt = $conexion->prepare(
		'SELECT mar_id, mar_nombre, mar_habilitada, mar_cod_ofima
		 FROM marcas
		 WHERE mar_cod_ofima = ? AND mar_id_empresa = ?
		 LIMIT 1'
	);
	if (!$stmt) {
		return $cache[$clave] = $vacio;
	}
	$stmt->bind_param('si', $codigo, $idEmpresa);
	$stmt->execute();
	$res = $stmt->get_result();
	$fila = $res ? $res->fetch_assoc() : null;
	$stmt->close();
	if (!$fila) {
		return $cache[$clave] = $vacio;
	}
	return $cache[$clave] = [
		'existe' => true,
		'habilitada' => !isset($fila['mar_habilitada']) || (int) $fila['mar_habilitada'] === 1,
		'nombre' => (string) ($fila['mar_nombre'] ?? ''),
		'id' => (int) ($fila['mar_id'] ?? 0),
		'codigo' => (string) ($fila['mar_cod_ofima'] ?? $codigo),
	];
}

/**
 * Resuelve un campo de categoría desde código Ofima del Excel.
 * Celda vacía en actualización conserva el ID actual.
 *
 * @return array{id:string,faltante:bool,problema:?string,codigo:string}
 */
function productosImportResolverCampoCategoria(
	mysqli $conexion,
	int $idEmpresa,
	$codigoExcel,
	int $idActual,
	int $grupoEsperado,
	string $etiqueta,
	bool $esAlta
): array {
	$codigo = productosImportCodigoOfimaTexto($codigoExcel);
	if ($codigo === '' || $codigo === '0') {
		if ($esAlta) {
			return ['id' => '0', 'faltante' => true, 'problema' => null, 'codigo' => ''];
		}
		$idActual = (int) $idActual;
		if ($idActual <= 0) {
			return ['id' => '0', 'faltante' => false, 'problema' => null, 'codigo' => ''];
		}
		$info = productosImportBuscarCategoriaPorId($conexion, $idEmpresa, $idActual, $grupoEsperado);
		$problema = null;
		if ($info['existe'] && !$info['habilitada']) {
			$problema = $etiqueta . ' deshabilitada'
				. ($info['nombre'] !== '' ? ' (' . $info['nombre'] . ')' : '')
				. ' [id ' . $idActual . ']';
		} elseif (!$info['existe']) {
			$problema = $etiqueta . ' inválida (id ' . $idActual . ')';
		}
		return [
			'id' => (string) $idActual,
			'faltante' => false,
			'problema' => $problema,
			'codigo' => (string) ($info['codigo'] ?? ''),
		];
	}

	$info = productosImportBuscarCategoriaPorCodigoOfima($conexion, $idEmpresa, $codigo, $grupoEsperado);
	if (!$info['existe']) {
		return [
			'id' => '0',
			'faltante' => false,
			'problema' => $etiqueta . ' inválida (código Ofima ' . $codigo . ')',
			'codigo' => $codigo,
		];
	}
	if (!$info['habilitada']) {
		return [
			'id' => (string) (int) $info['id'],
			'faltante' => false,
			'problema' => $etiqueta . ' deshabilitada'
				. ($info['nombre'] !== '' ? ' (' . $info['nombre'] . ')' : '')
				. ' [código Ofima ' . $codigo . ']',
			'codigo' => $codigo,
		];
	}
	return [
		'id' => (string) (int) $info['id'],
		'faltante' => false,
		'problema' => null,
		'codigo' => $codigo,
	];
}

/**
 * Resuelve marca/grupo desde código Ofima del Excel.
 *
 * @return array{id:string,faltante:bool,problema:?string,codigo:string}
 */
function productosImportResolverCampoMarca(
	mysqli $conexion,
	int $idEmpresa,
	$codigoExcel,
	int $idActual,
	string $etiqueta,
	bool $esAlta
): array {
	$codigo = productosImportCodigoOfimaTexto($codigoExcel);
	if ($codigo === '' || $codigo === '0') {
		if ($esAlta) {
			return ['id' => '0', 'faltante' => true, 'problema' => null, 'codigo' => ''];
		}
		$idActual = (int) $idActual;
		if ($idActual <= 0) {
			return ['id' => '0', 'faltante' => false, 'problema' => null, 'codigo' => ''];
		}
		$info = productosImportBuscarMarcaPorId($conexion, $idEmpresa, $idActual);
		$problema = null;
		if ($info['existe'] && !$info['habilitada']) {
			$problema = $etiqueta . ' deshabilitada'
				. ($info['nombre'] !== '' ? ' (' . $info['nombre'] . ')' : '')
				. ' [id ' . $idActual . ']';
		} elseif (!$info['existe']) {
			$problema = $etiqueta . ' inválida (id ' . $idActual . ')';
		}
		return [
			'id' => (string) $idActual,
			'faltante' => false,
			'problema' => $problema,
			'codigo' => (string) ($info['codigo'] ?? ''),
		];
	}

	$info = productosImportBuscarMarcaPorCodigoOfima($conexion, $idEmpresa, $codigo);
	if (!$info['existe']) {
		return [
			'id' => '0',
			'faltante' => false,
			'problema' => $etiqueta . ' inválida (código Ofima ' . $codigo . ')',
			'codigo' => $codigo,
		];
	}
	if (!$info['habilitada']) {
		return [
			'id' => (string) (int) $info['id'],
			'faltante' => false,
			'problema' => $etiqueta . ' deshabilitada'
				. ($info['nombre'] !== '' ? ' (' . $info['nombre'] . ')' : '')
				. ' [código Ofima ' . $codigo . ']',
			'codigo' => $codigo,
		];
	}
	return [
		'id' => (string) (int) $info['id'],
		'faltante' => false,
		'problema' => null,
		'codigo' => $codigo,
	];
}

/**
 * Busca categoría por ID interno (solo para conservar valor actual en actualización).
 *
 * @return array{existe:bool,habilitada:bool,nombre:string,id:int,codigo:string}
 */
function productosImportBuscarCategoriaPorId(
	mysqli $conexion,
	int $idEmpresa,
	int $id,
	int $grupoEsperado
): array {
	static $cache = [];
	$clave = $idEmpresa . ':ci:' . $grupoEsperado . ':' . $id;
	if (isset($cache[$clave])) {
		return $cache[$clave];
	}
	$vacio = ['existe' => false, 'habilitada' => false, 'nombre' => '', 'id' => 0, 'codigo' => ''];
	if ($id <= 0) {
		return $cache[$clave] = $vacio;
	}
	$stmt = $conexion->prepare(
		'SELECT catp_id, catp_nombre, catp_habilitada, catp_cod_grupo
		 FROM productos_categorias
		 WHERE catp_id = ? AND catp_grupo = ? AND catp_id_empresa = ?
		 LIMIT 1'
	);
	if (!$stmt) {
		return $cache[$clave] = $vacio;
	}
	$stmt->bind_param('iii', $id, $grupoEsperado, $idEmpresa);
	$stmt->execute();
	$res = $stmt->get_result();
	$fila = $res ? $res->fetch_assoc() : null;
	$stmt->close();
	if (!$fila) {
		return $cache[$clave] = $vacio;
	}
	return $cache[$clave] = [
		'existe' => true,
		'habilitada' => !isset($fila['catp_habilitada']) || (int) $fila['catp_habilitada'] === 1,
		'nombre' => (string) ($fila['catp_nombre'] ?? ''),
		'id' => (int) ($fila['catp_id'] ?? 0),
		'codigo' => productosImportCodigoOfimaTexto($fila['catp_cod_grupo'] ?? ''),
	];
}

/**
 * Busca marca por ID interno (solo para conservar valor actual en actualización).
 *
 * @return array{existe:bool,habilitada:bool,nombre:string,id:int,codigo:string}
 */
function productosImportBuscarMarcaPorId(mysqli $conexion, int $idEmpresa, int $id): array
{
	static $cache = [];
	$clave = $idEmpresa . ':mi:' . $id;
	if (isset($cache[$clave])) {
		return $cache[$clave];
	}
	$vacio = ['existe' => false, 'habilitada' => false, 'nombre' => '', 'id' => 0, 'codigo' => ''];
	if ($id <= 0) {
		return $cache[$clave] = $vacio;
	}
	$stmt = $conexion->prepare(
		'SELECT mar_id, mar_nombre, mar_habilitada, mar_cod_ofima
		 FROM marcas
		 WHERE mar_id = ? AND mar_id_empresa = ?
		 LIMIT 1'
	);
	if (!$stmt) {
		return $cache[$clave] = $vacio;
	}
	$stmt->bind_param('ii', $id, $idEmpresa);
	$stmt->execute();
	$res = $stmt->get_result();
	$fila = $res ? $res->fetch_assoc() : null;
	$stmt->close();
	if (!$fila) {
		return $cache[$clave] = $vacio;
	}
	return $cache[$clave] = [
		'existe' => true,
		'habilitada' => !isset($fila['mar_habilitada']) || (int) $fila['mar_habilitada'] === 1,
		'nombre' => (string) ($fila['mar_nombre'] ?? ''),
		'id' => (int) ($fila['mar_id'] ?? 0),
		'codigo' => productosImportCodigoOfimaTexto($fila['mar_cod_ofima'] ?? ''),
	];
}

/**
 * Resuelve códigos Ofima del Excel a IDs. Celda vacía en actualización = conservar actual.
 *
 * @return array{grupo1:string,categoria:string,grupo3:string,marca:string,validacion:array}
 */
function productosImportResolverClasificacionDesdeExcel(
	mysqli $conexion,
	int $idEmpresa,
	array $fila,
	?array $datosActuales,
	bool $esAlta
): array {
	$linea = productosImportResolverCampoCategoria(
		$conexion,
		$idEmpresa,
		$fila['prod_grupo1'] ?? '',
		(int) ($datosActuales['prod_grupo1'] ?? 0),
		1,
		'Línea',
		$esAlta
	);
	$sublinea = productosImportResolverCampoCategoria(
		$conexion,
		$idEmpresa,
		$fila['prod_categoria'] ?? '',
		(int) ($datosActuales['prod_categoria'] ?? 0),
		2,
		'Sublínea',
		$esAlta
	);
	$clasif = productosImportResolverCampoCategoria(
		$conexion,
		$idEmpresa,
		$fila['prod_grupo3'] ?? '',
		(int) ($datosActuales['prod_grupo3'] ?? 0),
		3,
		'Clasificación 1',
		$esAlta
	);
	$grupo = productosImportResolverCampoMarca(
		$conexion,
		$idEmpresa,
		$fila['prod_marca'] ?? '',
		(int) ($datosActuales['prod_marca'] ?? 0),
		'Grupo',
		$esAlta
	);

	$faltantes = [];
	$problemas = [];
	foreach (
		[
			['Línea', $linea],
			['Sublínea', $sublinea],
			['Clasificación 1', $clasif],
			['Grupo', $grupo],
		] as $item
	) {
		if (!empty($item[1]['faltante'])) {
			$faltantes[] = $item[0];
		}
		if (!empty($item[1]['problema'])) {
			$problemas[] = (string) $item[1]['problema'];
		}
	}

	$mensajePartes = [];
	if ($faltantes) {
		$mensajePartes[] = 'Faltan códigos Ofima: ' . implode(', ', $faltantes);
	}
	if ($problemas) {
		$mensajePartes[] = implode('; ', $problemas)
			. '. Se guarda en CRM pero no se integra con Ofima.';
	}

	$validacion = [
		'ok_obligatorios' => $faltantes === [],
		'apto_ofima' => $faltantes === [] && $problemas === [],
		'faltantes' => $faltantes,
		'problemas' => $problemas,
		'mensaje' => implode(' ', $mensajePartes),
		'grupo1' => $linea['id'],
		'categoria' => $sublinea['id'],
		'grupo3' => $clasif['id'],
		'marca' => $grupo['id'],
	];

	return [
		'grupo1' => $linea['id'],
		'categoria' => $sublinea['id'],
		'grupo3' => $clasif['id'],
		'marca' => $grupo['id'],
		'validacion' => $validacion,
	];
}

/**
 * Compara campos que autorizan UPDATE: nombre, línea, sublínea, clasificación 1,
 * grupo, precio lista, descuento web (solo CRM), Integrar Ofima y Habilitado.
 * Celda vacía de código/número conserva el valor actual.
 *
 * @return array{
 *   cambio:bool,cambio_ofima:bool,precio:float,precio_cambio:bool,
 *   descuento_web:float,descuento_web_cambio:bool,
 *   grupo1:string,categoria:string,grupo3:string,marca:string,integrar_ofima:int
 * }
 */
function productosImportDetectarCambios(array $datos, array $fila, int $habilitado, int $integrarOfima): array
{
	$precioActual = round((float) ($datos['prod_precio'] ?? 0), 2);
	$precioExcel = productosImportNumeroOpcional($fila['prod_precio'] ?? null);
	$precioNuevo = $precioExcel === null ? $precioActual : $precioExcel;

	$dctoWebActual = round((float) ($datos['prod_descuento_web'] ?? 0), 2);
	$dctoWebExcel = productosImportNumeroOpcional($fila['prod_descuento_web'] ?? null);
	$dctoWebNuevo = $dctoWebExcel === null ? $dctoWebActual : $dctoWebExcel;

	$grupo1 = productosImportIdGuardar($fila['prod_grupo1'] ?? '', $datos['prod_grupo1'] ?? '');
	$categoria = productosImportIdGuardar($fila['prod_categoria'] ?? '', $datos['prod_categoria'] ?? '');
	$grupo3 = productosImportIdGuardar($fila['prod_grupo3'] ?? '', $datos['prod_grupo3'] ?? '');
	$marca = productosImportIdGuardar($fila['prod_marca'] ?? '', $datos['prod_marca'] ?? '');
	$integradoActual = ((int) ($datos['prod_integrado_ofima'] ?? 0) === 1) ? 1 : 0;
	$integradoNuevo = $integradoActual === 1 ? 1 : ($integrarOfima === 1 ? 1 : 0);

	$cambiosOfima = [
		trim((string) ($datos['prod_nombre'] ?? '')) !== trim((string) ($fila['prod_nombre'] ?? '')),
		productosImportIdComparable($datos['prod_grupo1'] ?? '') !== $grupo1,
		productosImportIdComparable($datos['prod_categoria'] ?? '') !== $categoria,
		productosImportIdComparable($datos['prod_grupo3'] ?? '') !== $grupo3,
		productosImportIdComparable($datos['prod_marca'] ?? '') !== $marca,
		$precioActual !== $precioNuevo,
		$integradoActual !== $integradoNuevo,
		(((int) ($datos['prod_habilitado'] ?? 0) === 1) ? 1 : 0) !== ($habilitado === 1 ? 1 : 0),
	];
	$cambioDctoWeb = $dctoWebActual !== $dctoWebNuevo;
	$cambioOfima = in_array(true, $cambiosOfima, true);

	return [
		'cambio' => $cambioOfima || $cambioDctoWeb,
		'cambio_ofima' => $cambioOfima,
		'precio' => $precioNuevo,
		'precio_cambio' => $precioActual !== $precioNuevo,
		'descuento_web' => $dctoWebNuevo,
		'descuento_web_cambio' => $cambioDctoWeb,
		'grupo1' => $grupo1,
		'categoria' => $categoria,
		'grupo3' => $grupo3,
		'marca' => $marca,
		'integrar_ofima' => $integradoNuevo,
	];
}

/**
 * Procesa una fila ya normalizada del Excel.
 * @return array{ok:bool,tipo?:string,detalle?:array,ofima?:array,alerta_clasificacion?:array}
 */
function productosImportProcesarFila(
	mysqli $conexion,
	int $idEmpresa,
	bool $ofimaActiva,
	array $fila,
	int $usuarioId
): array {
	require_once RUTA_PROYECTO . '/usuarios/class/Producto.php';

	$referencia = trim((string) ($fila['prod_referencia'] ?? ''));
	$nombre = trim((string) ($fila['prod_nombre'] ?? ''));
	$integrarOfima = productosImportParseSiNo($fila['integrar_ofima'] ?? null);
	$habilitado = productosImportParseSiNo($fila['prod_habilitado'] ?? null);
	$nroFila = (int) ($fila['fila'] ?? 0);

	$detalleBase = productosImportItemDetalle([
		'prod_referencia' => $referencia,
		'prod_nombre' => $nombre,
	], $nroFila);

	if ($referencia === '' || $nombre === '' || $integrarOfima === null || $habilitado === null) {
		return [
			'ok' => false,
			'tipo' => 'invalido',
			'detalle' => $detalleBase + ['motivo' => 'Campos obligatorios o SI/NO inválido'],
		];
	}

	$errorDctoWeb = productosImportValidarDescuentoWeb($fila['prod_descuento_web'] ?? null);
	if ($errorDctoWeb !== null) {
		return [
			'ok' => false,
			'tipo' => 'invalido',
			'detalle' => $detalleBase + ['motivo' => 'Descuento web inválido', 'mensaje' => $errorDctoWeb],
		];
	}

	$refEsc = $conexion->real_escape_string($referencia);
	$consulta = $conexion->query(
		"SELECT * FROM productos
		 WHERE prod_referencia='{$refEsc}'
		   AND prod_id_empresa='{$idEmpresa}'
		 LIMIT 1"
	);
	$datos = $consulta ? $consulta->fetch_assoc() : null;
	$esAlta = !($datos && !empty($datos['prod_id']));

	if ($esAlta) {
		$resueltoAlta = productosImportResolverClasificacionDesdeExcel(
			$conexion,
			$idEmpresa,
			$fila,
			null,
			true
		);
		$validacionAlta = $resueltoAlta['validacion'];
		if (!$validacionAlta['ok_obligatorios']) {
			return [
				'ok' => false,
				'tipo' => 'invalido',
				'detalle' => $detalleBase + [
					'motivo' => 'Códigos Ofima de línea, sublínea, clasificación 1 y grupo son obligatorios para crear',
					'mensaje' => $validacionAlta['mensaje'],
				],
			];
		}

		$precioLista = is_numeric($fila['prod_precio'] ?? null) ? (float) $fila['prod_precio'] : 0;
		$dctoWebNuevo = productosImportNumeroOpcional($fila['prod_descuento_web'] ?? null);
		$dctoWeb = $dctoWebNuevo === null ? 0 : $dctoWebNuevo;
		$nombreEsc = $conexion->real_escape_string($nombre);
		$aptoOfima = !empty($validacionAlta['apto_ofima']);
		$integrarEfectivo = ($integrarOfima === 1 && $aptoOfima) ? 1 : 0;
		$grupo1Alta = (string) $resueltoAlta['grupo1'];
		$categoriaAlta = (string) $resueltoAlta['categoria'];
		$grupo3Alta = (string) $resueltoAlta['grupo3'];
		$marcaAlta = (string) $resueltoAlta['marca'];

		$conexion->query(
			"INSERT INTO productos(
				prod_referencia, prod_nombre, prod_grupo1, prod_categoria, prod_grupo3, prod_marca,
				prod_costo, prod_descuento1, prod_descuento2, prod_descuento_web, prod_utilidad,
				prod_precio_fabrica, prod_flete, prod_aduana, prod_costo_dolar,
				prod_visible, prod_habilitado, prod_id_empresa,
				prod_ultima_actualizacion, prod_ultima_actualizacion_usuario, prod_precio
			) VALUES (
				'{$refEsc}',
				'{$nombreEsc}',
				'" . $conexion->real_escape_string($grupo1Alta) . "',
				'" . $conexion->real_escape_string($categoriaAlta) . "',
				'" . $conexion->real_escape_string($grupo3Alta) . "',
				'" . $conexion->real_escape_string($marcaAlta) . "',
				'" . $conexion->real_escape_string((string) ($fila['prod_costo'] ?? '')) . "',
				'" . $conexion->real_escape_string((string) ($fila['prod_descuento1'] ?? '')) . "',
				'" . $conexion->real_escape_string((string) ($fila['prod_descuento2'] ?? '')) . "',
				'{$dctoWeb}',
				'" . $conexion->real_escape_string((string) ($fila['prod_utilidad'] ?? '')) . "',
				'" . $conexion->real_escape_string((string) ($fila['prod_precio_fabrica'] ?? '')) . "',
				'" . $conexion->real_escape_string((string) ($fila['prod_flete'] ?? '')) . "',
				'" . $conexion->real_escape_string((string) ($fila['prod_aduana'] ?? '')) . "',
				'" . $conexion->real_escape_string((string) ($fila['prod_costo_dolar'] ?? '')) . "',
				1,
				'" . (int) $habilitado . "',
				'{$idEmpresa}',
				now(),
				'{$usuarioId}',
				'{$precioLista}'
			)"
		);

		$productoId = (int) $conexion->insert_id;
		if ($productoId <= 0) {
			return [
				'ok' => false,
				'tipo' => 'invalido',
				'detalle' => $detalleBase + ['motivo' => 'No se pudo crear el producto', 'mensaje' => $conexion->error],
			];
		}

		$conexion->query(
			"INSERT INTO productos_bodegas(prodb_producto, prodb_bodega, prodb_fecha_actualizacion, prodb_usuario_actualizacion)
			 VALUES ('{$productoId}', 1, now(), '{$usuarioId}')"
		);

		$detalle = productosImportItemDetalle([
			'prod_referencia' => $referencia,
			'prod_nombre' => $nombre,
		], $nroFila, $productoId);

		$alerta = null;
		if (!$aptoOfima) {
			$detalle['mensaje'] = $validacionAlta['mensaje'];
			$alerta = $detalle + ['mensaje' => $validacionAlta['mensaje']];
		}

		$ofimaInfo = productosImportSincronizarOfima(
			$conexion,
			$idEmpresa,
			$ofimaActiva,
			$integrarEfectivo === 1,
			$productoId,
			$detalle,
			'CREATE'
		);
		if (!$aptoOfima && $integrarOfima === 1) {
			$ofimaInfo = [
				'estado' => 'omitido',
				'detalle' => $detalle + [
					'mensaje' => 'No se integró con Ofima: ' . $validacionAlta['mensaje'],
				],
			];
		}

		return [
			'ok' => true,
			'tipo' => 'creado',
			'detalle' => $detalle,
			'ofima' => $ofimaInfo,
			'alerta_clasificacion' => $alerta,
		];
	}

	$productoId = (int) $datos['prod_id'];
	$detalle = productosImportItemDetalle([
		'prod_referencia' => $referencia,
		'prod_nombre' => $nombre,
	], $nroFila, $productoId);

	$resuelto = productosImportResolverClasificacionDesdeExcel(
		$conexion,
		$idEmpresa,
		$fila,
		$datos,
		false
	);
	// DetectarCambios trabaja con IDs internos ya resueltos desde código Ofima.
	$fila['prod_grupo1'] = $resuelto['grupo1'];
	$fila['prod_categoria'] = $resuelto['categoria'];
	$fila['prod_grupo3'] = $resuelto['grupo3'];
	$fila['prod_marca'] = $resuelto['marca'];

	$cambios = productosImportDetectarCambios($datos, $fila, (int) $habilitado, (int) $integrarOfima);
	$integrarOfima = (int) ($cambios['integrar_ofima'] ?? 0);

	$validacion = $resuelto['validacion'];
	$aptoOfima = !empty($validacion['apto_ofima']);
	// En actualización solo alertar códigos errados/deshabilitados (no productos antiguos sin clasificación).
	$alerta = null;
	if (!empty($validacion['problemas'])) {
		$alerta = $detalle + [
			'mensaje' => implode('; ', $validacion['problemas'])
				. '. Se guarda en CRM pero no se integra con Ofima.',
		];
	}

	if (!$cambios['cambio']) {
		return [
			'ok' => true,
			'tipo' => 'sin_cambios',
			'detalle' => $detalle,
			'alerta_clasificacion' => $alerta,
		];
	}

	$precioLista = $cambios['precio'];
	$precioAnterior = round((float) ($datos['prod_precio'] ?? 0), 2);
	if ($cambios['precio_cambio']) {
		$conexion->query(
			"INSERT INTO productos_historial_precios(php_producto, php_precio_anterior, php_precio_nuevo, php_usuario, php_causa)
			 VALUES('{$productoId}', '{$precioAnterior}', '{$precioLista}', '{$usuarioId}', 1)"
		);
	}

	$nombreEsc = $conexion->real_escape_string($nombre);
	$grupo1Esc = $conexion->real_escape_string($cambios['grupo1']);
	$categoriaEsc = $conexion->real_escape_string($cambios['categoria']);
	$grupo3Esc = $conexion->real_escape_string($cambios['grupo3']);
	$marcaEsc = $conexion->real_escape_string($cambios['marca']);
	$dctoWeb = (float) ($cambios['descuento_web'] ?? 0);
	$actualizado = $conexion->query(
		"UPDATE productos SET
		prod_nombre='{$nombreEsc}',
		prod_grupo1='{$grupo1Esc}',
		prod_categoria='{$categoriaEsc}',
		prod_grupo3='{$grupo3Esc}',
		prod_marca='{$marcaEsc}',
		prod_precio='{$precioLista}',
		prod_descuento_web='{$dctoWeb}',
		" . ($integrarOfima === 1 ? '' : "prod_integrado_ofima='0',") . "
		prod_habilitado='" . (int) $habilitado . "',
		prod_ultima_actualizacion=now(),
		prod_ultima_actualizacion_usuario='{$usuarioId}'
		WHERE prod_id='{$productoId}'
		  AND prod_id_empresa='{$idEmpresa}'"
	);
	if (!$actualizado) {
		return [
			'ok' => false,
			'tipo' => 'invalido',
			'detalle' => $detalle + ['motivo' => 'No se pudo actualizar el producto', 'mensaje' => $conexion->error],
		];
	}

	$puedeSyncOfima = !empty($cambios['cambio_ofima']) && $aptoOfima && $integrarOfima === 1;
	if ($puedeSyncOfima) {
		$ofimaInfo = productosImportSincronizarOfima(
			$conexion,
			$idEmpresa,
			$ofimaActiva,
			true,
			$productoId,
			$detalle,
			((int) ($datos['prod_integrado_ofima'] ?? 0) === 1) ? 'UPDATE' : 'CREATE'
		);
	} elseif (!$aptoOfima && $integrarOfima === 1 && !empty($cambios['cambio_ofima'])) {
		$ofimaInfo = [
			'estado' => 'omitido',
			'detalle' => $detalle + [
				'mensaje' => 'No se integró con Ofima: ' . $validacion['mensaje'],
			],
		];
	} elseif (empty($cambios['cambio_ofima'])) {
		$ofimaInfo = ['estado' => 'omitido', 'detalle' => $detalle + ['mensaje' => 'Solo cambios CRM (p. ej. descuento web)']];
	} else {
		$ofimaInfo = productosImportSincronizarOfima(
			$conexion,
			$idEmpresa,
			$ofimaActiva,
			false,
			$productoId,
			$detalle,
			'UPDATE'
		);
	}

	if ($alerta) {
		$detalle['mensaje'] = $validacion['mensaje'];
	}

	// Precio lista o descuento web cambiaron: actualizar precio web en el CMS (si el producto está publicado).
	$cmsInfo = null;
	if (!empty($cambios['precio_cambio']) || !empty($cambios['descuento_web_cambio'])) {
		$cmsInfo = productosImportSincronizarPrecioWebCms($conexion, $productoId, $detalle);
	}

	return [
		'ok' => true,
		'tipo' => 'actualizado',
		'detalle' => $detalle,
		'ofima' => $ofimaInfo,
		'alerta_clasificacion' => $alerta,
		'cms' => $cmsInfo,
	];
}

function productosImportSincronizarOfima(
	mysqli $conexion,
	int $idEmpresa,
	bool $ofimaActiva,
	bool $integrar,
	int $productoId,
	array $detalle,
	string $tipoOperacion
): array {
	if (!$integrar) {
		return ['estado' => 'omitido', 'detalle' => $detalle];
	}
	if (!$ofimaActiva) {
		return [
			'estado' => 'error',
			'detalle' => $detalle + [
				'operacion' => $tipoOperacion,
				'mensaje' => 'Ofima no está activo en la empresa',
			],
		];
	}

	try {
		$sync = Producto::sincronizarConOfima($productoId, $conexion, $idEmpresa, $tipoOperacion);
		if (!empty($sync['success'])) {
			return [
				'estado' => strtoupper($tipoOperacion) === 'UPDATE' ? 'actualizado' : 'creado',
				'detalle' => $detalle,
			];
		}
		return [
			'estado' => 'error',
			'detalle' => $detalle + [
				'operacion' => $tipoOperacion,
				'mensaje' => (string) ($sync['error'] ?? $sync['message'] ?? 'Error Ofima'),
			],
		];
	} catch (Throwable $e) {
		error_log('Import productos Ofima: ' . $e->getMessage());
		return [
			'estado' => 'error',
			'detalle' => $detalle + [
				'operacion' => $tipoOperacion,
				'mensaje' => $e->getMessage(),
			],
		];
	}
}

function productosImportResultadoVacio(): array
{
	return [
		'creados' => [],
		'actualizados' => [],
		'sin_cambios' => [],
		'duplicados' => [],
		'invalidos' => [],
		'alertas_clasificacion' => [],
		'cms_actualizados' => [],
		'cms_errores' => [],
		'ofima_creados' => [],
		'ofima_actualizados' => [],
		'ofima_errores' => [],
		'ofima_omitidos' => [],
	];
}

function productosImportAcumularResultado(array &$resultado, array $proc): void
{
	if (empty($proc['ok'])) {
		$resultado['invalidos'][] = $proc['detalle'] ?? [];
		return;
	}
	if (($proc['tipo'] ?? '') === 'creado') {
		$resultado['creados'][] = $proc['detalle'];
	} elseif (($proc['tipo'] ?? '') === 'actualizado') {
		$resultado['actualizados'][] = $proc['detalle'];
	} elseif (($proc['tipo'] ?? '') === 'sin_cambios') {
		$resultado['sin_cambios'][] = $proc['detalle'];
	} elseif (($proc['tipo'] ?? '') === 'duplicado') {
		$resultado['duplicados'][] = $proc['detalle'] ?? [];
	}

	if (!empty($proc['alerta_clasificacion']) && is_array($proc['alerta_clasificacion'])) {
		$resultado['alertas_clasificacion'][] = $proc['alerta_clasificacion'];
	}

	$cms = $proc['cms'] ?? null;
	if (is_array($cms)) {
		$estadoCms = (string) ($cms['estado'] ?? '');
		if ($estadoCms === 'actualizado') {
			$resultado['cms_actualizados'][] = $cms['detalle'] ?? [];
		} elseif ($estadoCms === 'error') {
			$resultado['cms_errores'][] = $cms['detalle'] ?? [];
		}
	}

	$ofima = $proc['ofima'] ?? null;
	if (!is_array($ofima)) {
		return;
	}
	$estado = (string) ($ofima['estado'] ?? '');
	$det = $ofima['detalle'] ?? ($proc['detalle'] ?? []);
	if ($estado === 'creado') {
		$resultado['ofima_creados'][] = $det;
	} elseif ($estado === 'actualizado') {
		$resultado['ofima_actualizados'][] = $det;
	} elseif ($estado === 'omitido') {
		$resultado['ofima_omitidos'][] = $det;
	} elseif ($estado === 'error') {
		$resultado['ofima_errores'][] = $det;
	}
}
