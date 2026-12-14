<?php
require_once __DIR__ . '/global.php';

try {
	$conexion = new mysqli(DB_HOST, DB_USERNAME, DB_PASSWORD, DB_NAME);
	if ($conexion->connect_errno || !$conexion->set_charset(DB_ENCODE)) {
		throw new RuntimeException($conexion->connect_error ?? $conexion->error);
	}
	// El desplazamiento permite usar la hora local aunque MariaDB no tenga zonas horarias instaladas.
	$desplazamiento = (new DateTimeImmutable())->format('P');
	if (!$conexion->query("SET time_zone = '$desplazamiento'")) {
		throw new RuntimeException($conexion->error);
	}
} catch (Throwable $error) {
	error_log('Fallo de conexión a BD: ' . $error->getMessage());
	if (PHP_SAPI === 'cli') {
		fwrite(STDERR, "Error interno de base de datos\n");
		exit(1);
	}
	http_response_code(500);
	exit('Error interno de base de datos');
}

if (!function_exists('ejecutarConsulta')) {
	function ejecutarConsulta($sql)
	{
		global $conexion;
		$query = $conexion->query($sql);
		return $query;
	}

	function ejecutarConsultaSimpleFila($sql)
	{
		global $conexion;
		$query = $conexion->query($sql);
		$row = $query->fetch_assoc();
		return $row;
	}
	function ejecutarConsulta_retornarID($sql)
	{
		global $conexion;
		$query = $conexion->query($sql);
		if ($query === false) return false;
		return $conexion->insert_id;
	}

	function limpiarCadena($str)
	{
		global $conexion;
		return mysqli_real_escape_string($conexion, trim($str));
	}

	/**
	 * Ejecuta una consulta preparada. $params es un array de valores;
	 * $types es la cadena de tipos mysqli (ej. 'isss'). Si se omite se infiere.
	 * Devuelve el resultado (SELECT) o true/false (INSERT/UPDATE/DELETE).
	 */
	function ejecutarPreparada($sql, $params = [], $types = '')
	{
		global $conexion;
		$stmt = $conexion->prepare($sql);
		if ($stmt === false) {
			error_log('No se pudo preparar la consulta: ' . $conexion->error);
			return false;
		}
		if (!empty($params)) {
			if ($types === '') {
				$types = '';
				foreach ($params as $p) {
					$types .= is_int($p) ? 'i' : (is_float($p) ? 'd' : 's');
				}
			}
			$stmt->bind_param($types, ...$params);
		}
		if (!$stmt->execute()) {
			error_log('No se pudo ejecutar la consulta: ' . $stmt->error);
			$stmt->close();
			return false;
		}
		$resultado = $stmt->get_result();
		$stmt->close();
		return $resultado === false ? true : $resultado;
	}

	/**
	 * Igual que ejecutarPreparada pero devolviendo solo la primera fila (array)
	 * o null si no hay resultados.
	 */
	function ejecutarPreparadaFila($sql, $params = [], $types = '')
	{
		$resultado = ejecutarPreparada($sql, $params, $types);
		if ($resultado === false || $resultado === true) return null;
		$fila = $resultado->fetch_assoc();
		return $fila === null ? null : $fila;
	}

	function ejecutarTransaccion(callable $operacion)
	{
		global $conexion;
		if (!$conexion->begin_transaction()) {
			throw new RuntimeException('No se pudo iniciar la transacción');
		}
		try {
			$resultado = $operacion();
			if (!$conexion->commit()) {
				throw new RuntimeException('No se pudo confirmar la transacción');
			}
			return $resultado;
		} catch (Throwable $error) {
			$conexion->rollback();
			throw $error;
		}
	}

	function guardarCambio($sql, $params = [])
	{
		if (ejecutarPreparada($sql, $params) !== true) {
			throw new RuntimeException('No se pudo guardar la operación');
		}
	}

	function insertarYObtenerId($sql, $params)
	{
		global $conexion;
		guardarCambio($sql, $params);
		return (int) $conexion->insert_id;
	}
}
