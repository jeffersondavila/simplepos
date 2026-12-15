-- Datos ficticios de Guatemala. Importes en quetzales (GTQ).
-- Generado: 2026-05-18
-- Importar DESPUES de simplepos.sql

USE `simplepos`;

SET FOREIGN_KEY_CHECKS = 0;
SET time_zone = '-06:00';

-- ========================================================
-- EMPRESA
-- ========================================================
INSERT INTO `empresa` (`idempresa`, `nombre`, `nit`, `direccion`, `telefono`, `email`, `imagen`, `fechacreacion`, `estado`) VALUES
(1, 'Distribuidora El Progreso', '9000000-K', '4a calle 2-23, zona 1, Ciudad de Guatemala', '+502 2222-3344', 'contacto@elprogreso.example', '', NOW(), 1);

-- ========================================================
-- SUCURSALES
-- ========================================================
INSERT INTO `sucursal` (`idsucursal`, `nombre`, `idempresa`, `fechacreacion`, `estado`) VALUES
(1, 'Sucursal Central',    1, NOW(), 1),
(2, 'Sucursal Norte',      1, NOW(), 1),
(3, 'Sucursal Quetzaltenango', 1, NOW(), 1);

-- ========================================================
-- USUARIOS
-- Contraseña de demostración: admin (SHA256)
-- ========================================================
INSERT INTO `usuarios` (`idusuario`, `nombre`, `apellidopaterno`, `apellidomaterno`, `tipodocumento`, `numdocumento`, `direccion`, `telefono`, `correo`, `cargo`, `clave`, `imagen`, `estado`) VALUES
(1, 'Carlos', 'Mendoza', 'Rivera',    'DPI', '9000000010000', 'Colonia La Florida, zona 19, Guatemala', '+502 5555-1001', 'cmendoza@elprogreso.example',   'Administrador', '8c6976e5b5410415bde908bd4dee15dfb167a9c873fc4bb8a81f6f2ab448a918', '', 1),
(2, 'Maria',  'Hernandez', 'Lopez',   'DPI', '9000000020000', 'Zona 1, Mixco, Guatemala',               '+502 5555-1002', 'mhernandez@elprogreso.example', 'Vendedor',      '8c6976e5b5410415bde908bd4dee15dfb167a9c873fc4bb8a81f6f2ab448a918', '', 1),
(3, 'Jose',   'Garcia', 'Morales',   'DPI', '9000000030000', 'Zona 1, Villa Nueva, Guatemala',         '+502 5555-1003', 'jgarcia@elprogreso.example',    'Vendedor',      '8c6976e5b5410415bde908bd4dee15dfb167a9c873fc4bb8a81f6f2ab448a918', '', 1),
(4, 'Ana',    'Martinez', 'Perez',   'DPI', '9000000040000', 'Zona 3, Quetzaltenango',                 '+502 5555-1004', 'amartinez@elprogreso.example',  'Bodeguero',     '8c6976e5b5410415bde908bd4dee15dfb167a9c873fc4bb8a81f6f2ab448a918', '', 1),
(5, 'Luis',   'Ramirez', 'Castro',   'DPI', '9000000050000', 'Zona 1, Chinautla, Guatemala',           '+502 5555-1005', 'lramirez@elprogreso.example',   'Vendedor',      '8c6976e5b5410415bde908bd4dee15dfb167a9c873fc4bb8a81f6f2ab448a918', '', 1);

-- Permisos: admin tiene todos
INSERT INTO `permiso` (`idpermiso`, `nombre`) VALUES
(1, 'Escritorio'), 
(2, 'Almacén'), 
(3, 'Compras'), 
(4, 'Ventas'),
(5, 'Acceso'), 
(6, 'Consulta de compras'), 
(7, 'Consulta de ventas'), 
(8, 'Configuración');

INSERT INTO `rol` (`idpermiso`, `idusuario`) VALUES
(1,1),(2,1),(3,1),(4,1),(5,1),(6,1),(7,1),(8,1),
-- Vendedores: escritorio, ventas y consulta de ventas.
(1,2),(4,2),(7,2),
(1,3),(4,3),(7,3),
(1,5),(4,5),(7,5),
-- Bodega: escritorio, almacén y compras.
(1,4),(2,4),(3,4);

-- ========================================================
-- CATEGORIAS
-- ========================================================
INSERT INTO `categoria` (`idcategoria`, `nombre`, `fechacreacion`, `estado`) VALUES
(1,  'Lacteos',              NOW(), 1),
(2,  'Bebidas',              NOW(), 1),
(3,  'Granos y Cereales',    NOW(), 1),
(4,  'Limpieza',             NOW(), 1),
(5,  'Snacks',               NOW(), 1),
(6,  'Carnes y Embutidos',   NOW(), 1),
(7,  'Panaderia',            NOW(), 1),
(8,  'Higiene Personal',     NOW(), 1),
(9,  'Condimentos',          NOW(), 1),
(10, 'Congelados',           NOW(), 1);

-- ========================================================
-- MÉTODOS DE PAGO
-- ========================================================
INSERT INTO `metodos_pago` (`idmetodopago`, `nombre`, `activo`) VALUES
(1, 'Efectivo', 1),
(2, 'Tarjeta de crédito', 1),
(3, 'Tarjeta de débito', 1),
(4, 'Transferencia bancaria', 1),
(5, 'QR', 1);

SET FOREIGN_KEY_CHECKS = 1;
