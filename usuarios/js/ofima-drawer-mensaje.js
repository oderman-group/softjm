/**
 * Presenta la respuesta de Ofima como mensaje y los datos enviados como listado.
 * Espera el texto guardado en pedid_ofima_respuesta (texto plano o { respuesta, enviado }).
 */
(function (window) {
	'use strict';

	var ETIQUETAS_CAMPO = {
		numero: 'Número de pedido',
		cliente_identificacion: 'Identificación del cliente',
		fecha: 'Fecha',
		observaciones: 'Observaciones',
		vendedor: 'Vendedor',
		documento: 'Documento',
		mensaje: 'Mensaje',
		message: 'Mensaje',
		error: 'Error',
		referencia: 'Referencia',
		nombre: 'Producto',
		cantidad: 'Cantidad',
		valor: 'Valor',
		descuento: 'Descuento',
		impuesto: 'Impuesto'
	};

	var CAMPOS_OCULTOS = {
		id_empresa: true,
		producto_id: true,
		cliente_id: true
	};

	var CAMPOS_CABECERA = ['numero', 'cliente_identificacion', 'fecha', 'observaciones', 'vendedor'];

	function parsearJson(valor) {
		if (valor == null) return null;
		if (typeof valor === 'object') return valor;
		var texto = String(valor).trim();
		if (!texto) return null;
		try {
			return JSON.parse(texto);
		} catch (e) {
			return null;
		}
	}

	function textoPlano(valor) {
		if (valor == null) return '';
		if (typeof valor === 'string') return valor;
		try {
			return JSON.stringify(valor);
		} catch (e) {
			return String(valor);
		}
	}

	function separarPartes(texto) {
		var respuesta = texto || 'Sin mensaje de Ofima.';
		var enviado = null;
		var data = parsearJson(texto);
		if (data && typeof data === 'object' && !Array.isArray(data)
			&& Object.prototype.hasOwnProperty.call(data, 'enviado')
			&& Object.prototype.hasOwnProperty.call(data, 'respuesta')) {
			respuesta = data.respuesta;
			enviado = data.enviado;
		}
		return { respuesta: respuesta, enviado: enviado };
	}

	function desenvolverRespuesta(valor) {
		var actual = valor;
		var vueltas = 0;
		while (vueltas < 4) {
			var parsed = parsearJson(actual);
			if (parsed == null) break;
			if (Array.isArray(parsed)) {
				actual = parsed.length === 1 ? parsed[0] : parsed;
				break;
			}
			if (typeof parsed === 'object' && parsed.respuesta != null && parsed.enviado == null) {
				actual = parsed.respuesta;
				vueltas++;
				continue;
			}
			actual = parsed;
			break;
		}
		return actual;
	}

	function primerTexto(objeto, claves) {
		for (var i = 0; i < claves.length; i++) {
			var valor = objeto[claves[i]];
			if (valor != null && String(valor).trim() !== '') {
				return String(valor).trim();
			}
		}
		return '';
	}

	function mensajeDeRespuesta(respuesta) {
		var datos = desenvolverRespuesta(respuesta);
		if (datos == null || typeof datos !== 'object') {
			return {
				texto: String(datos == null ? (respuesta || 'Sin mensaje de Ofima.') : datos).trim() || 'Sin mensaje de Ofima.',
				detalles: []
			};
		}
		if (Array.isArray(datos)) {
			var textos = datos.map(function (item) {
				return mensajeDeRespuesta(item).texto;
			}).filter(Boolean);
			return {
				texto: textos.join(' ') || 'Sin mensaje de Ofima.',
				detalles: []
			};
		}

		var mensaje = primerTexto(datos, ['mensaje', 'message', 'error', 'detalle', 'descripcion']);
		var detalles = [];
		Object.keys(datos).forEach(function (clave) {
			if (CAMPOS_OCULTOS[clave]) return;
			if (clave === 'mensaje' || clave === 'message' || clave === 'error' || clave === 'detalle' || clave === 'descripcion' || clave === 'success') return;
			var valor = datos[clave];
			if (valor == null || typeof valor === 'object') return;
			var texto = String(valor).trim();
			if (!texto) return;
			detalles.push({ etiqueta: etiquetaCampo(clave), valor: texto });
		});

		if (!mensaje) {
			mensaje = detalles.length ? 'Ofima devolvió estos datos.' : 'Sin mensaje de Ofima.';
		}
		return { texto: mensaje, detalles: detalles };
	}

	function esRespuestaExitosa(texto, estado) {
		if (String(estado) === '1') return true;
		if (String(estado) === '2') return false;
		var partes = separarPartes(texto);
		var datos = desenvolverRespuesta(partes.respuesta);
		if (datos && typeof datos === 'object' && !Array.isArray(datos)) {
			var mensaje = primerTexto(datos, ['mensaje', 'message']);
			if (/exitos/i.test(mensaje) || datos.success === true) return true;
		}
		return /pedido creado exitosamente/i.test(textoPlano(partes.respuesta));
	}

	function etiquetaCampo(clave) {
		if (ETIQUETAS_CAMPO[clave]) return ETIQUETAS_CAMPO[clave];
		return String(clave || '')
			.replace(/_/g, ' ')
			.replace(/\b\w/g, function (letra) { return letra.toUpperCase(); });
	}

	function formatearFecha(valor) {
		var texto = String(valor || '').trim();
		var partes = texto.match(/^(\d{4})-(\d{2})-(\d{2})/);
		if (!partes) return texto;
		return partes[3] + '/' + partes[2] + '/' + partes[1];
	}

	function formatearNumero(valor, decimales) {
		var numero = Number(valor);
		if (!isFinite(numero)) return String(valor);
		return numero.toLocaleString('es-CO', {
			minimumFractionDigits: decimales,
			maximumFractionDigits: decimales
		});
	}

	function formatearValorCampo(clave, valor) {
		if (valor == null || String(valor).trim() === '') {
			if (clave === 'observaciones') return 'Sin observaciones';
			return '—';
		}
		if (clave === 'fecha') return formatearFecha(valor);
		if (clave === 'vendedor' && String(valor).trim() === '0') return 'Sin vendedor';
		if (clave === 'valor') return '$' + formatearNumero(valor, 2);
		if (clave === 'cantidad') return formatearNumero(valor, Number(valor) % 1 === 0 ? 0 : 2);
		if (clave === 'descuento' || clave === 'impuesto') return formatearNumero(valor, 2) + '%';
		return String(valor).trim();
	}

	function crearElemento(tag, clase, texto) {
		var el = document.createElement(tag);
		if (clase) el.className = clase;
		if (texto != null) el.textContent = texto;
		return el;
	}

	function renderMensaje(contenedor, respuesta, exitoso) {
		contenedor.innerHTML = '';
		contenedor.classList.toggle('is-ok', !!exitoso);
		contenedor.classList.toggle('is-error', !exitoso);

		var info = mensajeDeRespuesta(respuesta);
		contenedor.appendChild(crearElemento('p', 'ofima-drawer-mensaje-texto', info.texto));

		if (!info.detalles.length) return;
		var lista = crearElemento('dl', 'ofima-drawer-datos');
		info.detalles.forEach(function (detalle) {
			lista.appendChild(crearElemento('dt', '', detalle.etiqueta));
			lista.appendChild(crearElemento('dd', '', detalle.valor));
		});
		contenedor.appendChild(lista);
	}

	function pedidoDesdeEnviado(enviado) {
		var datos = parsearJson(enviado);
		if (datos == null) return null;
		if (Array.isArray(datos)) {
			return datos.length ? datos[0] : null;
		}
		return typeof datos === 'object' ? datos : null;
	}

	function renderListadoCampos(contenedor, objeto, claves) {
		var lista = crearElemento('dl', 'ofima-drawer-datos');
		claves.forEach(function (clave) {
			if (!Object.prototype.hasOwnProperty.call(objeto, clave) || CAMPOS_OCULTOS[clave]) return;
			lista.appendChild(crearElemento('dt', '', etiquetaCampo(clave)));
			lista.appendChild(crearElemento('dd', '', formatearValorCampo(clave, objeto[clave])));
		});
		if (lista.childNodes.length) contenedor.appendChild(lista);
	}

	function renderItems(contenedor, items) {
		if (!Array.isArray(items) || !items.length) {
			contenedor.appendChild(crearElemento('p', 'ofima-drawer-vacio', 'No se enviaron productos.'));
			return;
		}
		var titulo = crearElemento('p', 'ofima-drawer-subtitulo', 'Productos (' + items.length + ')');
		contenedor.appendChild(titulo);

		var columnas = ['referencia', 'nombre', 'cantidad', 'valor', 'descuento', 'impuesto'];
		var wrap = crearElemento('div', 'ofima-drawer-tabla-wrap');
		var tabla = crearElemento('table', 'ofima-drawer-tabla');
		var thead = document.createElement('thead');
		var filaHead = document.createElement('tr');
		filaHead.appendChild(crearElemento('th', '', '#'));
		columnas.forEach(function (clave) {
			var claseHead = '';
			if (clave === 'cantidad') claseHead = 'is-cant';
			else if (clave !== 'referencia' && clave !== 'nombre') claseHead = 'is-num';
			var th = crearElemento('th', claseHead, etiquetaCampo(clave));
			filaHead.appendChild(th);
		});
		thead.appendChild(filaHead);
		tabla.appendChild(thead);

		var tbody = document.createElement('tbody');
		items.forEach(function (item, indice) {
			var fila = document.createElement('tr');
			fila.appendChild(crearElemento('td', '', String(indice + 1)));
			columnas.forEach(function (clave) {
				var clase = 'is-num';
				if (clave === 'referencia') clase = 'is-ref';
				else if (clave === 'nombre') clase = 'is-nombre';
				else if (clave === 'cantidad') clase = 'is-cant';
				var valor = item && Object.prototype.hasOwnProperty.call(item, clave) ? item[clave] : '';
				fila.appendChild(crearElemento('td', clase, formatearValorCampo(clave, valor)));
			});
			tbody.appendChild(fila);
		});
		tabla.appendChild(tbody);
		wrap.appendChild(tabla);
		contenedor.appendChild(wrap);
	}

	function renderEnviado(contenedor, enviado) {
		contenedor.innerHTML = '';
		var pedido = pedidoDesdeEnviado(enviado);
		if (!pedido || typeof pedido !== 'object') {
			var texto = typeof enviado === 'string' ? enviado.trim() : '';
			contenedor.appendChild(crearElemento(
				'p',
				'ofima-drawer-vacio',
				texto || 'No hay datos enviados para mostrar.'
			));
			return;
		}

		var clavesCabecera = CAMPOS_CABECERA.filter(function (clave) {
			return Object.prototype.hasOwnProperty.call(pedido, clave);
		});
		Object.keys(pedido).forEach(function (clave) {
			if (clave === 'items' || CAMPOS_OCULTOS[clave]) return;
			if (clavesCabecera.indexOf(clave) === -1) clavesCabecera.push(clave);
		});
		renderListadoCampos(contenedor, pedido, clavesCabecera);
		renderItems(contenedor, pedido.items);
	}

	function abrir(texto, titulo, estado) {
		var drawer = document.getElementById('drawerOfimaError');
		var overlay = document.getElementById('drawerOfimaOverlay');
		var cajaMensaje = document.getElementById('drawerOfimaTexto');
		var cajaEnviado = document.getElementById('drawerOfimaEnviado');
		var labelEnviado = document.getElementById('drawerOfimaEnviadoLabel');
		var drawerTitulo = document.getElementById('drawerOfimaTitulo');
		if (!drawer || !cajaMensaje) return;

		var exitoso = esRespuestaExitosa(texto, estado);
		drawer.classList.toggle('is-ok', exitoso);
		if (drawerTitulo) {
			drawerTitulo.textContent = exitoso ? 'Enviado a Ofima' : (titulo || 'Error al enviar a Ofima');
		}

		var partes = separarPartes(texto);
		renderMensaje(cajaMensaje, partes.respuesta, exitoso);

		var hayEnviado = partes.enviado != null && partes.enviado !== '';
		if (cajaEnviado && labelEnviado) {
			if (hayEnviado) renderEnviado(cajaEnviado, partes.enviado);
			else cajaEnviado.innerHTML = '';
			cajaEnviado.hidden = !hayEnviado;
			labelEnviado.hidden = !hayEnviado;
		}

		drawer.classList.add('is-open');
		if (overlay) overlay.classList.add('is-open');
		drawer.setAttribute('aria-hidden', 'false');
	}

	function cerrar() {
		var drawer = document.getElementById('drawerOfimaError');
		var overlay = document.getElementById('drawerOfimaOverlay');
		if (!drawer) return;
		drawer.classList.remove('is-open');
		if (overlay) overlay.classList.remove('is-open');
		drawer.setAttribute('aria-hidden', 'true');
	}

	function iniciar() {
		var botonCerrar = document.getElementById('cerrarOfimaMensaje');
		var overlay = document.getElementById('drawerOfimaOverlay');
		if (botonCerrar) botonCerrar.addEventListener('click', cerrar);
		if (overlay) overlay.addEventListener('click', cerrar);
		document.addEventListener('click', function (e) {
			var boton = e.target.closest ? e.target.closest('.js-ofima-mensaje') : null;
			if (!boton) return;
			e.preventDefault();
			abrir(boton.getAttribute('data-mensaje') || '', 'Respuesta de Ofima', boton.getAttribute('data-estado'));
		});
	}

	window.OfimaDrawerMensaje = {
		iniciar: iniciar,
		abrir: abrir,
		cerrar: cerrar
	};
})(window);
