# CLAUDE.md

Este archivo proporciona orientación a Claude Code (claude.ai/code) cuando trabaja con el código de este repositorio.

## Descripción del Proyecto

El sistema de punto de venta y gestión de inventario está construido con PHP y MySQL. Soporta operaciones multi-sucursal, control de acceso basado en roles y generación de reportes PDF. La interfaz está en español.

## Ejecución de la Aplicación

Este proyecto corre sobre XAMPP/LAMPP. No requiere compilación — los archivos PHP se sirven directamente.

- **Iniciar servidor:** `sudo /opt/lampp/lampp start`
- **Acceder a la app:** abrir la ruta de instalación del proyecto en el servidor local.
- **Entry point:** `index.php` redirige a `vistas/login.html`
- **Configuración PHP:** `config/global.php` (carga variables de `.env`), `config/Conexion.php` (conexión + helpers), `config/auth.php` (helper `requireAuth()` de control de sesión)
- **Variables de entorno:** Copiar `.env.example` a `.env` y ajustar credenciales. `config/global.php` las carga automáticamente con fallback a valores por defecto (host `localhost`, BD `simplepos`, usuario `root`, sin contraseña).

Este proyecto no tiene pruebas automatizadas, configuraciones de linter ni gestores de paquetes.

## Arquitectura

La aplicación sigue un patrón MVC personalizado de 3 capas:

| Capa          | Directorio | Rol                                                   |
| ------------- | ---------- | ----------------------------------------------------- |
| Modelos       | `modelos/` | Lógica de negocio + consultas a BD (12 clases PHP)    |
| Controladores | `ajax/`    | Manejadores de peticiones AJAX, un archivo por modelo |
| Vistas        | `vistas/`  | Plantillas HTML/PHP; el JS vive en `vistas/scripts/`  |

**Flujo de una petición:**

1. Las vistas hacen llamadas AJAX POST a `ajax/<modulo>.php?op=<accion>`
2. El manejador AJAX instancia el modelo correspondiente y llama a un método
3. El modelo ejecuta una consulta usando las funciones helper de `Conexion.php` y retorna JSON

**Reportes** (`reportes/`) usan la librería FPDF 1.81 (`fpdf181/`) para generar PDFs.

## Convenciones de Base de Datos

- **Eliminación lógica:** Todas las entidades tienen una columna `estado` (1 = activo, 0 = inactivo). Nunca eliminar registros físicamente; usar los métodos `activar()`/`desactivar()` del modelo.
- **Claves primarias:** `id<nombretabla>` (ej. `idproducto`, `idventa`)
- **Marcas de tiempo:** `fechacreacion` usando `CURRENT_TIMESTAMP` o `NOW()`
- **Contraseñas:** `password_hash()`/`password_verify()` para credenciales nuevas. Se mantiene compatibilidad temporal con hashes SHA-256 legacy solo para migración transparente en login.

## Convenciones de los Modelos

Cada clase modelo sigue esta interfaz estándar:

```php
insertar()    // INSERT
editar()      // UPDATE
mostrar()     // SELECT fila única
listar()      // SELECT todos los registros activos
desactivar()  // SET estado = 0
activar()     // SET estado = 1
```

Funciones helper de base de datos (definidas en `config/Conexion.php`):

```php
ejecutarConsulta($sql)              // Retorna un conjunto de resultados
ejecutarConsultaSimpleFila($sql)    // Retorna una sola fila como array
ejecutarConsulta_retornarID($sql)   // Retorna el último ID insertado (false si la query falló)
limpiarCadena($str)                 // Solo SQL-escape (mysqli_real_escape_string) — usar en toda entrada del usuario antes de la consulta
ejecutarPreparada($sql, $params, $types='')      // Consulta preparada (SELECT => resultado, DML => bool)
ejecutarPreparadaFila($sql, $params, $types='')  // Devuelve primera fila o null
```

Toda salida de datos de BD hacia HTML/JSON debe pasar por `htmlspecialchars()` en el punto de salida (en `ajax/*.php` y vistas) — `limpiarCadena()` ya no hace HTML-encoding, así que el escape de salida es responsabilidad de cada handler.

## Autenticación

Todo endpoint en `ajax/*.php` (excepto `usuario.php` case `verificar`, que es el propio login) debe llamar a `requireAuth()` (definida en `config/auth.php`) al inicio del archivo. Corta la ejecución con 401 si no hay `$_SESSION['idusuario']`.

Además:

- **Sesión segura:** usar `iniciarSesionSegura()` en vistas/controladores que inicializan sesión (cookies `HttpOnly`, `SameSite=Lax`, `Secure` en HTTPS).
- **CSRF:** toda operación de escritura debe validar `verificarCsrf()`. El token se inyecta en frontend desde `vistas/footer.php` y se envía por `X-CSRF-TOKEN`.
- **Permisos por endpoint:** aplicar `requerirPermiso('<clave>')` o `requerirAlgunPermiso([...])` según módulo antes de ejecutar operaciones.
- **Salida segura:** no imprimir datos de BD/sesión sin `htmlspecialchars()` en vistas/handlers.

## Convenciones del Frontend

- **Framework:** Bootstrap 3.3.7 + plantilla AdminLTE
- **Patrón AJAX:** `$.ajax({ url: '../ajax/modulo.php?op=accion', type: 'POST', data: ... })`
- **Tablas:** DataTables con extensiones responsive
- **Modales:** Diálogos modal de Bootstrap para formularios de creación/edición
- **Subida de archivos:** Solo se aceptan jpg/jpeg/png; se almacenan en `files/productos/` o `files/usuarios/` con nombres basados en timestamp

## Lógica de Negocio Clave

- **Gestión de stock:** Las compras y ventas operan en una sola sucursal. Las escrituras de operaciones, movimientos y anulaciones se ejecutan en transacciones InnoDB. Si una anulación deja stock negativo, se revierte toda la operación. Los ajustes manuales de la ficha guardan el saldo anterior, el nuevo y su responsable.
- **Ventas:** `Importe.php` calcula en centavos. El descuento se captura por unidad y se guarda por renglón. La suma de `pagos_venta.monto` coincide con el total en ventas nuevas. El efectivo recibido y el cambio se guardan por separado. Los tickets utilizan el total registrado.
- **Traspasos:** Al completar una solicitud pendiente, se descuenta el stock de origen y se abona el mismo código en destino. Se crea la ficha en destino si hace falta. Una solicitud pendiente no reserva existencias.
- **Personas:** Clientes y proveedores comparten la tabla `persona`, distinguidos por `tipopersona`.
- **Escritorio:** `vistas/escritorio.php` ejecuta consultas analíticas a través de `modelos/Consultas.php` para los mejores clientes, productos más/menos vendidos y comparaciones por período.

## Rutas de Subida de Archivos

- Imágenes de productos: `files/productos/`
- Imágenes de usuarios: `files/usuarios/`
- Logo para reportes: `reportes/logo.png`
