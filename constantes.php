<?php
require_once ('sensitive.php');

define('ID_DOC_COTIZACION', 1);
define('ID_DOC_REMISION', 2);
define('ID_DOC_PEDIDO', 3);
define('ID_DOC_FACTURA', 4);
define('URL_TUTORIAL', 'https://www.loom.com/share/308bdd148ddc4bffb2af76e27e3d5139');
define('ID_COMPANY_OWNER', 1);

// IVA (%) usado en precios de productos (lista + IVA, web + IVA).
define('PRODUCTOS_IVA_PORCENTAJE', 19);

// Constantes para 'clientes'
define('CLI_CATEGORIA_PROSPECTO', 1);
define('CLI_CATEGORIA_CLIENTE', 2);
define('CLI_CATEGORIA_DEALER', 3);

// Constantes para 'clientes_tikets'
define('TIK_ESTADO_ABIERTO', 1);
define('TIK_ESTADO_CERRADO', 2);

define('TICKET_COMERCIAL', 1);
define('TICKET_SOPORTE', 2);

//Seguimientos
define('SEGUIMIENTO_COMERCIAL', 1);
define('SEGUIMIENTO_SOPORTE', 2);

define('TICKET_PRIORIDAD_NORMAL', 1);
define('TICKET_PRIORIDAD_URGENTE', 2);
define('TICKET_PRIORIDAD_MUY_URGENTE', 3);

// Constantes para 'cotizacion_productos'
define('CZPP_TIPO_COTZ', 1);
define('CZPP_TIPO_PED', 2);
define('CZPP_TIPO_REM', 3);
define('CZPP_TIPO_FACT', 4);
define('CZPP_TIPO_IMPORTACION', 5);

// Constantes para 'facturacion'
define('FACT_TIPO_VENTA', 1);
define('FACT_TIPO_COMPRA', 2);

// Constantes para 'facturacion_abonos'
define('FPAB_MEDIO_CONSIG', 1);
define('FPAB_MEDIO_TRANSF', 2);
define('FPAB_MEDIO_WEB', 3);
define('FPAB_MEDIO_EFECTIVO', 4);
define('FPAB_MEDIO_CHEQUE', 5);
define('FPAB_MEDIO_EFECTY', 6);
define('FPAB_MEDIO_GANA', 7);
define('FPAB_MEDIO_OTRO', 8);

// Constantes para 'facturas'
define('FACTURA_TIPO_VENTA', 1);
define('FACTURA_TIPO_COMPRA', 2);

// Constantes para 'notificaciones'
define('NOT_ESTADO_PENDIENTE', 1);
define('NOT_ESTADO_COMPLETA', 2);

// Constantes para 'pedidos'
define('PEDID_ESTADO_PREPARACION', 1);
define('PEDID_ESTADO_CAMINO', 2);
define('PEDID_ESTADO_ENTREGADO', 3);

// Constantes para 'remisiones'
define('REM_ESTADO_CERTIFICADO_VIGENTE', 1);
define('REM_ESTADO_CERTIFICADO_VENCIDO', 2);
define('REM_ESTADO_CERTIFICADO_PROVISIONAL', 3);
define('REM_ESTADO_CERTIFICADO_ACTUALIZADO', 4);

// Constantes para 'remisiones'
define('REM_TIPOS_EQUIPOS_NUEVO', 1);
define('REM_TIPOS_EQUIPOS_USADO', 2);

// TIPOS USUARIOS
define('ADMIN', 1);

define('CIUDAD_DESCONOCIDA', 1121);
define('CIUDADES_INTERNACIONALES', 1122);

//MONEDAS
define('MONEDA_COP', 1);
define('MONEDA_USD', 2);