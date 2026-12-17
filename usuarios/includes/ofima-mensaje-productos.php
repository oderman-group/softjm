<?php
/**
 * Completa el mensaje guardado de Ofima con el nombre actual del producto.
 * El payload enviado a Ofima no incluye el nombre; se resuelve por referencia solo para mostrarlo.
 */

/**
 * @return array<int, string>
 */
function ofimaReferenciasDesdeMensaje(string $texto): array
{
	$referencias = [];
	$data = json_decode($texto, true);
	if (!is_array($data)) {
		return $referencias;
	}

	$enviado = $data;
	if (array_key_exists('enviado', $data) && array_key_exists('respuesta', $data)) {
		$enviado = $data['enviado'];
		if (is_string($enviado)) {
			$enviado = json_decode($enviado, true);
		}
	}
	if (!is_array($enviado)) {
		return $referencias;
	}

	$pedidos = isset($enviado['items']) || isset($enviado['numero']) ? [$enviado] : $enviado;
	foreach ($pedidos as $pedido) {
		if (!is_array($pedido) || empty($pedido['items']) || !is_array($pedido['items'])) {
			continue;
		}
		foreach ($pedido['items'] as $item) {
			if (!is_array($item)) {
				continue;
			}
			$referencia = trim((string) ($item['referencia'] ?? ''));
			if ($referencia !== '') {
				$referencias[$referencia] = $referencia;
			}
		}
	}

	return array_values($referencias);
}

/**
 * @param array<int, string> $referencias
 * @return array<string, string>
 */
function ofimaNombresPorReferencia(mysqli $conexion, int $idEmpresa, array $referencias): array
{
	$referencias = array_values(array_unique(array_filter(array_map('strval', $referencias), static function ($ref) {
		return trim($ref) !== '';
	})));
	if ($idEmpresa <= 0 || $referencias === []) {
		return [];
	}

	$nombres = [];
	foreach (array_chunk($referencias, 200) as $lote) {
		$placeholders = implode(',', array_fill(0, count($lote), '?'));
		$sql = "SELECT prod_referencia, prod_nombre
			FROM productos
			WHERE prod_id_empresa = ?
			  AND prod_referencia IN ($placeholders)";
		$stmt = $conexion->prepare($sql);
		if (!$stmt) {
			continue;
		}
		$tipos = 'i' . str_repeat('s', count($lote));
		$params = array_merge([$idEmpresa], $lote);
		$stmt->bind_param($tipos, ...$params);
		$stmt->execute();
		$resultado = $stmt->get_result();
		while ($fila = $resultado->fetch_assoc()) {
			$ref = trim((string) ($fila['prod_referencia'] ?? ''));
			if ($ref === '') {
				continue;
			}
			$nombres[$ref] = trim((string) ($fila['prod_nombre'] ?? ''));
		}
		$stmt->close();
	}

	return $nombres;
}

/**
 * @param array<int, string> $mensajes
 * @return array<string, string>
 */
function ofimaNombresDesdeMensajes(mysqli $conexion, int $idEmpresa, array $mensajes): array
{
	$referencias = [];
	foreach ($mensajes as $mensaje) {
		foreach (ofimaReferenciasDesdeMensaje((string) $mensaje) as $referencia) {
			$referencias[$referencia] = $referencia;
		}
	}
	return ofimaNombresPorReferencia($conexion, $idEmpresa, array_values($referencias));
}

/**
 * @param array<string, string> $nombresPorReferencia
 */
function ofimaMensajeConNombresProductos(string $texto, array $nombresPorReferencia): string
{
	if ($texto === '' || $nombresPorReferencia === []) {
		return $texto;
	}

	$data = json_decode($texto, true);
	if (!is_array($data)) {
		return $texto;
	}

	$esSobre = array_key_exists('enviado', $data) && array_key_exists('respuesta', $data);
	$enviado = $esSobre ? $data['enviado'] : $data;
	if (is_string($enviado)) {
		$enviado = json_decode($enviado, true);
	}
	if (!is_array($enviado)) {
		return $texto;
	}

	$esLista = !isset($enviado['items']) && !isset($enviado['numero']);
	$pedidos = $esLista ? $enviado : [$enviado];
	foreach ($pedidos as $indice => $pedido) {
		if (!is_array($pedido) || empty($pedido['items']) || !is_array($pedido['items'])) {
			continue;
		}
		foreach ($pedido['items'] as $itemIndice => $item) {
			if (!is_array($item)) {
				continue;
			}
			$referencia = trim((string) ($item['referencia'] ?? ''));
			if ($referencia === '' || !isset($nombresPorReferencia[$referencia])) {
				continue;
			}
			$pedido['items'][$itemIndice]['nombre'] = $nombresPorReferencia[$referencia];
		}
		$pedidos[$indice] = $pedido;
	}

	$enviadoConNombres = $esLista ? $pedidos : $pedidos[0];
	if ($esSobre) {
		$data['enviado'] = $enviadoConNombres;
	} else {
		$data = $enviadoConNombres;
	}

	$json = json_encode($data, JSON_UNESCAPED_UNICODE);
	return $json === false ? $texto : $json;
}
