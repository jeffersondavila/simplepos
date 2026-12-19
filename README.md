<div align="center">

# Sistema de punto de venta

Sistema web de gestión de ventas, compras e inventario para negocios minoristas con soporte multi-sucursal.

[![PHP](https://img.shields.io/badge/PHP-7.4+-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-5.7+-4479A1?logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Bootstrap](https://img.shields.io/badge/Bootstrap-3.3.7-563D7C?logo=bootstrap&logoColor=white)](https://getbootstrap.com/)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE)

</div>

---

## Capturas de pantalla

### Dashboard

Panel de control con métricas en tiempo real: ventas del día, semana y mes, mejores clientes y productos más vendidos.

![Dashboard](public/img/screenshots/dashboard.png)

---

### Registro de ventas

Flujo completo de venta: búsqueda de productos, aplicación de descuentos por ítem y selección de múltiples métodos de pago.

![Ventas](public/img/screenshots/ventas.png)

---

### Inventario

Listado de artículos por sucursal con indicadores visuales de bajo stock (≤ 10 unidades).

![Inventario](public/img/screenshots/inventario.png)

---

### Ticket de venta (PDF)

Comprobante generado automáticamente al cerrar una venta, listo para imprimir o compartir.

<div align="center">
  <img src="public/img/screenshots/reporte.png" alt="Ticket PDF" width="360" />
</div>

---

## Características

- **Ventas:** Registro por sucursal con descuentos unitarios y pagos aplicados al mismo total que figura en el ticket.
- **Compras:** Ingreso por sucursal con costo por renglón y actualización inmediata del stock.
- **Inventario:** Control de stock por sucursal con alertas de bajo stock (≤ 10 unidades).
- **Traspasos:** Solicitudes con origen y destino. Al completarlas, se descuenta el origen y se abona el destino en una sola transacción.
- **Clientes y Proveedores:** Administración unificada de personas.
- **Usuarios y Permisos:** Roles con control de acceso por módulo.
- **Reportes PDF:** Ventas por rango de fechas, inventario y tickets de venta.
- **Escritorio analítico:** Métricas en tiempo real (ventas del día/semana/mes, mejores clientes, productos más vendidos).
- **Seguridad reforzada:** Sesión endurecida, validación CSRF en operaciones de escritura, controles por permiso en endpoints AJAX y escape de salida en respuestas HTML/JSON.

---

## Tecnologías

| Componente    | Tecnología                     |
| ------------- | ------------------------------ |
| Backend       | PHP 7+ (MySQLi)                |
| Base de datos | MySQL / MariaDB                |
| Frontend      | Bootstrap 3.3.7 + AdminLTE     |
| JavaScript    | jQuery 3, DataTables, Chart.js |
| Reportes PDF  | FPDF 1.81                      |
| Servidor      | Apache (XAMPP / LAMPP)         |

---

## Requisitos

- XAMPP / LAMPP con PHP, MySQLi (`mysqlnd`), `mbstring` y MySQL o MariaDB habilitados
- PHP 7.4 o superior
- MySQL 5.7 o superior

---

## Instalación

**1. Clonar el repositorio**

Clona el repositorio o copia sus archivos a `/opt/lampp/htdocs/punto-de-venta`.

**2. Importar la estructura**

```bash
mysql -u root -p < simplepos.sql
```

**3. Configurar la conexión**

Copiar el archivo de ejemplo y ajustar los valores según tu entorno:

```bash
cp .env.example .env
```

```env
DB_HOST=localhost
DB_NAME=simplepos
DB_USERNAME=root
DB_PASSWORD=
PRO_TIMEZONE=America/Guatemala
PRO_MONEDA=Q
```

La configuración inicial usa quetzales (GTQ), español de Guatemala y la hora de `America/Guatemala`. Los formularios admiten DPI (CUI), NIT y pasaporte. En clientes también está disponible Consumidor final (`CF`). Las fichas existentes conservan el documento registrado al editar otros datos.

**4. Crear el primer usuario o cargar la demostración**

Para una instalación nueva con datos propios, ejecute el siguiente comando desde la raíz. Escriba la contraseña cuando el comando la solicite.

```bash
php scripts/crear-admin.php MI_CUI_DE_13_DIGITOS
```

Si el administrador usa un NIT o un pasaporte, indique `NIT` o `PASAPORTE` como segundo argumento.
El comando también inicializa los permisos y los métodos de pago de la instalación.

Para una instalación de demostración, importe el seeder en la base recién creada antes de crear usuarios o datos propios.

```bash
mysql -u root -p simplepos < simplepos_seeder.sql
```

La cuenta de administrador de la demostración usa el CUI ficticio `9000000010000` y la contraseña `admin`.

**5. Iniciar el servidor**

```bash
sudo /opt/lampp/lampp start
```

**6. Acceder al sistema**

```
http://localhost/punto-de-venta/
```

---

## Actualizar una base existente

Durante una ventana sin operaciones y con una copia de la base, configure `.env` para la instalación que está actualizando y ejecute las migraciones pendientes desde la raíz del proyecto. Los comandos admiten reejecución.

```bash
php migraciones/001_integridad_operativa.php
php migraciones/002_historial_precios.php
php migraciones/003_catalogo_metodos_pago.php
php migraciones/004_presentaciones_articulo.php
```

La migración `001` agrega las sucursales a compras, ventas y traspasos y corrige las asignaciones si detecta el catálogo de permisos de la demostración anterior. Los usuarios deben volver a iniciar sesión para cargar sus permisos actuales.

Las ventas históricas conservan el total, el detalle y los pagos originales. El ticket identifica las diferencias si los registros de una venta antigua no cuadran. Los traspasos históricos completados conservan su estado y sus saldos. Para completar una solicitud antigua pendiente con un solo origen, seleccione su destino en el listado.

En una operación nueva, ventas y compras se registran en una sola sucursal. Los traspasos buscan el mismo código de artículo en el destino y crean su ficha cuando hace falta. Si el código está duplicado dentro de una sucursal, el traspaso se detiene sin mover unidades. El historial de ajustes de stock del catálogo registra quién cambió el saldo, cuándo y en qué sucursal.

La migración `002` agrega **Historial de precios** al listado de artículos. Desde el primer cambio, la bitácora guarda los precios de compra y venta anteriores y nuevos, la fecha, la sucursal y el usuario. Las compras, ventas y recibos históricos conservan los importes registrados en sus renglones. El reporte de inventario muestra precios vigentes.

La migración `003` deja el catálogo con `idmetodopago`, `nombre` y `activo`. Las ventas de un solo método y cada cobro se vinculan al catálogo por el identificador numérico. Para las ventas históricas sin detalle se vinculan los métodos reconocidos y se conserva la descripción original.

La migración `004` habilita la configuración de Caja en la ficha del artículo. Los renglones existentes quedan como Unidad con equivalencia 1. El stock sigue en unidades y las compras, ventas y solicitudes de traspaso conservan la equivalencia aplicada al registrarse. El QR del artículo agrega una Unidad por lectura.

---

## Solución de problemas

**La página no carga**
Verifica que LAMPP esté activo: `sudo /opt/lampp/lampp status`. Si Apache o MySQL están detenidos, reinicia con `sudo /opt/lampp/lampp restart`.

**Error de conexión a la base de datos**
Confirma que la base de datos `simplepos` fue importada correctamente y que las credenciales en el archivo `.env` coinciden con tu entorno.

**Imágenes de productos no se muestran**
Verifica que las carpetas `files/productos/` y `files/usuarios/` tengan permisos de escritura: `chmod -R 755 files/`.

---

## Seguridad implementada

### 1. Sesión y autenticación

- La sesión se inicia mediante `iniciarSesionSegura()` (`config/auth.php`) con cookies `HttpOnly`, `SameSite=Lax` y `Secure` cuando aplica HTTPS.
- Todos los endpoints `ajax/*.php` protegidos requieren sesión activa con `requireAuth()`/`requiereAutenticacion()`.
- Después del login se regenera el ID de sesión (`regenerarSesion()`) para mitigar fijación de sesión.

### 2. CSRF para operaciones de escritura

- Se genera un token por sesión con `csrfToken()`.
- El frontend lo adjunta automáticamente en peticiones AJAX (`vistas/footer.php`) mediante cabecera `X-CSRF-TOKEN`.
- Las operaciones que crean/editan/anulan/activan/desactivan validan token con `verificarCsrf()`.

### 3. Control de acceso por módulo

- Los handlers AJAX usan `requerirPermiso()` o `requerirAlgunPermiso()` según el caso (`almacen`, `compras`, `ventas`, `acceso`, `consultac`, `consultav`, `configuracion`).
- Si el usuario no tiene permiso, la API responde `403 Forbidden`.

### 4. Contraseñas y migración de hashes

- Nuevas contraseñas y cambios de clave usan `password_hash()` (bcrypt/argon2 según PHP).
- Login usa `verifyPassword()` y acepta hash legacy SHA-256 solo para migración transparente.
- Cuando un usuario inicia sesión con hash legacy válido, se re-hashea automáticamente a formato moderno.
- Nunca se expone el hash de contraseña en respuestas JSON de usuario/login.

### 5. Endurecimiento de entrada/salida

- IDs de entrada en rutas críticas se normalizan a entero antes de consultas.
- Salidas en HTML/JSON sensibles se escapan con `htmlspecialchars()` en controladores y vistas.
- La conexión a BD no expone detalles técnicos al cliente; los errores se registran en el log del servidor.

---

## Estructura del proyecto

```
punto-de-venta/
├── config/          # Configuración de BD, autenticación y helpers
├── modelos/         # Clases de modelo (lógica de negocio y consultas SQL)
├── ajax/            # Controladores AJAX (punto de entrada de peticiones)
├── vistas/          # Plantillas HTML/PHP
│   └── scripts/     # JavaScript por módulo
├── reportes/        # Generación de reportes PDF (FPDF)
├── fpdf181/         # Librería FPDF
├── public/          # Assets estáticos (CSS, JS, imágenes, plugins)
└── files/           # Archivos subidos por el usuario
    ├── productos/   # Imágenes de productos
    └── usuarios/    # Fotos de perfil
```

---

## Módulos

| Módulo               | Descripción                                |
| -------------------- | ------------------------------------------ |
| Escritorio           | Panel de control con métricas y analíticas |
| Artículos            | Gestión de productos e inventario          |
| Categorías           | Clasificación de productos                 |
| Ventas               | Registro y anulación de ventas             |
| Compras              | Órdenes de compra a proveedores            |
| Traspasos            | Transferencia de stock entre sucursales    |
| Clientes             | Administración de clientes                 |
| Proveedores          | Administración de proveedores              |
| Usuarios             | Gestión de cuentas del sistema             |
| Perfiles y Permisos  | Control de acceso por rol                  |
| Empresa y Sucursales | Configuración del negocio                  |

---

## Contribuir

Las contribuciones son bienvenidas. Para cambios significativos, abre un issue primero para discutir qué te gustaría modificar.

1. Haz fork del repositorio
2. Crea una rama para tu feature (`git checkout -b feature/nueva-funcionalidad`)
3. Haz commit de tus cambios (`git commit -m 'feat: agregar nueva funcionalidad'`)
4. Haz push a la rama (`git push origin feature/nueva-funcionalidad`)
5. Abre un Pull Request

---

## Colaboradores

<table>
  <tr>
    <td align="center">
      <a href="https://github.com/Jandres25">
        <img src="https://github.com/Jandres25.png" width="80" /><br/>
        <sub><b>Jandres25</b></sub>
      </a>
    </td>
    <td align="center">
      <a href="https://github.com/carlosguerra12">
        <img src="https://github.com/carlosguerra12.png" width="80" /><br/>
        <sub><b>carlosguerra12</b></sub>
      </a>
    </td>
  </tr>
</table>

---

## Licencia

<div align="center">

[MIT](LICENSE)

</div>

---

<div align="center">

Hecho con ❤️ por [WorkTeam01](https://github.com/WorkTeam01)

</div>
