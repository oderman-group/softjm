<?php
/**
 * Drawer compartido para mostrar la respuesta de Ofima y los datos enviados.
 * Usado por cotizaciones.php y pedidos.php. El render lo hace js/ofima-drawer-mensaje.js.
 */
?>
<div id="drawerOfimaOverlay"></div>
<aside id="drawerOfimaError" aria-hidden="true">
	<div class="drawer-header">
		<h2 id="drawerOfimaTitulo">Error al enviar a Ofima</h2>
		<button type="button" class="drawer-close" id="cerrarOfimaMensaje" aria-label="Cerrar">×</button>
	</div>
	<div class="drawer-body">
		<p class="drawer-label" id="drawerOfimaRespuestaLabel">Respuesta de Ofima</p>
		<div id="drawerOfimaTexto" class="ofima-drawer-mensaje"></div>
		<p class="drawer-label is-second" id="drawerOfimaEnviadoLabel" hidden>Datos enviados</p>
		<div id="drawerOfimaEnviado" class="ofima-drawer-enviado" hidden></div>
	</div>
</aside>
<script src="js/ofima-drawer-mensaje.js?v=20261217d"></script>
