<?php
require_once 'config.php';
require_once 'models/Usuario.php';
require_once 'models/Asignacion.php';
require_once 'models/Comercio.php';
require_once 'models/Factura.php';
require_once 'models/AsignacionAsesor.php';
require_once 'models/Historial.php';

/**
 * Controlador de Coordinador
 * Maneja todas las operaciones específicas del rol coordinador
 * Incluye gestión de comercios, facturas y carga de archivos CSV
 */
class CoordinadorController {
    private $usuario_model;
    private $asignacion_model;
    private $comercio_model;
    private $factura_model;
    private $asignacion_asesor_model;
    private $historial_model;

    public function __construct() {
        $this->usuario_model = new Usuario();
        $this->asignacion_model = new Asignacion();
        $this->comercio_model = new Comercio();
        $this->factura_model = new Factura();
        $this->asignacion_asesor_model = new AsignacionAsesor();
        $this->historial_model = new Historial();
    }

    /**
     * Obtener estadísticas del coordinador
     * @param string $coordinador_cedula
     * @return array
     */
    public function obtenerEstadisticas($coordinador_cedula) {
        try {
            $conn = getDBConnection();
            
            // Obtener asesores asignados
            $asesores = $this->asignacion_model->obtenerAsesoresPorCoordinador($coordinador_cedula);
            
            // Obtener estadísticas de bases_comercios
            $query = "SELECT COUNT(*) as total_bases FROM bases_comercios WHERE estado = 'activo'";
            $stmt = $conn->prepare($query);
            $stmt->execute();
            $bases_clientes = $stmt->fetch(PDO::FETCH_ASSOC)['total_bases'] ?? 0;
            
            // Obtener estadísticas de comercios
            $query = "SELECT COUNT(*) as total_comercios FROM comercio";
            $stmt = $conn->prepare($query);
            $stmt->execute();
            $total_comercios = $stmt->fetch(PDO::FETCH_ASSOC)['total_comercios'] ?? 0;
            
            // Comercios activos
            $query = "SELECT COUNT(*) as comercios_activos FROM comercio WHERE estado = 'activo'";
            $stmt = $conn->prepare($query);
            $stmt->execute();
            $comercios_activos = $stmt->fetch(PDO::FETCH_ASSOC)['comercios_activos'] ?? 0;
            
            // Comercios nuevos (últimos 30 días)
            $query = "SELECT COUNT(*) as comercios_nuevos FROM comercio 
                     WHERE fecha_creacion >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
            $stmt = $conn->prepare($query);
            $stmt->execute();
            $comercios_nuevos = $stmt->fetch(PDO::FETCH_ASSOC)['comercios_nuevos'] ?? 0;
            
            // Obtener estadísticas de facturas
            $query = "SELECT COUNT(*) as total_facturas, 
                     COALESCE(SUM(valor_factura), 0) as total_valor_facturas
                     FROM factura";
            $stmt = $conn->prepare($query);
            $stmt->execute();
            $facturas_data = $stmt->fetch(PDO::FETCH_ASSOC);
            $total_facturas = $facturas_data['total_facturas'] ?? 0;
            $total_valor_facturas = $facturas_data['total_valor_facturas'] ?? 0;
            
            // Obtener estadísticas de tareas
            $tareas_stats = $this->obtenerEstadisticasTareas($coordinador_cedula);
            
            // Obtener comercios gestionados (con al menos una gestión)
            // Intentar usar comercio_id, si no usar cliente_id mapeando
            // Como cliente_id puede referenciar comercio.id, contamos ambos casos
            $query = "SELECT COUNT(DISTINCT COALESCE(g.comercio_id, g.cliente_id)) as gestionados
                     FROM gestiones g
                     WHERE g.comercio_id IS NOT NULL OR g.cliente_id IS NOT NULL";
            $stmt = $conn->prepare($query);
            $stmt->execute();
            $comercios_gestionados = $stmt->fetch(PDO::FETCH_ASSOC)['gestionados'] ?? 0;
            
            // Calcular comercios pendientes
            $comercios_pendientes = max(0, $total_comercios - $comercios_gestionados);
            
            // Calcular eficiencia
            $eficiencia = $total_comercios > 0 ? round(($comercios_gestionados / $total_comercios) * 100, 1) : 0;
            
            return [
                'asesores_asignados' => count($asesores),
                'asesores_activos' => count(array_filter($asesores, function($a) { return ($a['estado'] ?? 'activo') === 'activo'; })),
                'bases_clientes' => $bases_clientes,
                'tareas_realizadas' => $tareas_stats['tareas_completadas'] ?? 0,
                'total_clientes' => $total_comercios, // Para compatibilidad con la vista
                'total_comercios' => $total_comercios,
                'comercios_activos' => $comercios_activos,
                'comercios_inactivos' => ($total_comercios - $comercios_activos),
                'tareas_pendientes' => $tareas_stats['tareas_pendientes'] ?? 0,
                'comercios_nuevos' => $comercios_nuevos,
                'tareas_en_progreso' => $tareas_stats['tareas_en_progreso'] ?? 0,
                'total_facturas' => $total_facturas,
                'total_contratos' => $total_facturas, // Para compatibilidad con la vista
                'total_valor_facturas' => $total_valor_facturas,
                'total_cartera' => $total_valor_facturas, // Para compatibilidad con la vista
                'clientes_gestionados' => $comercios_gestionados,
                'clientes_pendientes' => $comercios_pendientes,
                'eficiencia' => $eficiencia
            ];
        } catch (Exception $e) {
            error_log("Error al obtener estadísticas del coordinador: " . $e->getMessage());
            return [
                'asesores_asignados' => 0,
                'asesores_activos' => 0,
                'bases_clientes' => 0,
                'tareas_realizadas' => 0,
                'total_clientes' => 0,
                'total_comercios' => 0,
                'comercios_activos' => 0,
                'comercios_inactivos' => 0,
                'tareas_pendientes' => 0,
                'comercios_nuevos' => 0,
                'tareas_en_progreso' => 0,
                'total_facturas' => 0,
                'total_contratos' => 0,
                'total_valor_facturas' => 0,
                'total_cartera' => 0,
                'clientes_gestionados' => 0,
                'clientes_pendientes' => 0,
                'eficiencia' => 0
            ];
        }
    }

    /**
     * Obtener número de bases de comercios registradas
     * @return int
     */
    private function obtenerNumeroBases() {
        try {
            $conn = getDBConnection();
            $query = "SELECT COUNT(*) as total_bases FROM bases_comercios WHERE estado = 'activo'";
            $stmt = $conn->prepare($query);
            $stmt->execute();
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result['total_bases'] ?? 0;
        } catch (Exception $e) {
            error_log("Error al obtener número de bases: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Obtener estadísticas de comercios
     * @return array
     */
    public function obtenerEstadisticasComercios() {
        try {
            $conn = getDBConnection();
            
            // Contar total de comercios
            $query = "SELECT COUNT(*) as total_comercios FROM comercio";
            $stmt = $conn->prepare($query);
            $stmt->execute();
            $total_comercios = $stmt->fetch(PDO::FETCH_ASSOC)['total_comercios'] ?? 0;
            
            // Contar total de facturas
            $query = "SELECT COUNT(*) as total_facturas FROM factura";
            $stmt = $conn->prepare($query);
            $stmt->execute();
            $total_facturas = $stmt->fetch(PDO::FETCH_ASSOC)['total_facturas'] ?? 0;
            
            // Contar comercios activos
            $query = "SELECT COUNT(*) as comercios_activos FROM comercio WHERE estado = 'activo'";
            $stmt = $conn->prepare($query);
            $stmt->execute();
            $comercios_activos = $stmt->fetch(PDO::FETCH_ASSOC)['comercios_activos'] ?? 0;
            
            return [
                'success' => true,
                'total_comercios' => $total_comercios,
                'total_facturas' => $total_facturas,
                'comercios_activos' => $comercios_activos
            ];
        } catch (Exception $e) {
            error_log("Error al obtener estadísticas de comercios: " . $e->getMessage());
            return [
                'success' => false,
                'total_comercios' => 0,
                'total_facturas' => 0,
                'comercios_activos' => 0
            ];
        }
    }

    /**
     * Obtener comercios registrados
     * @param string $coordinador_cedula
     * @return array
     */
    public function obtenerComercios($coordinador_cedula) {
        try {
            return $this->comercio_model->obtenerTodos();
        } catch (Exception $e) {
            error_log("Error al obtener comercios: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener facturas registradas
     * @param string $coordinador_cedula
     * @return array
     */
    public function obtenerFacturas($coordinador_cedula) {
        try {
            return $this->factura_model->obtenerTodos();
        } catch (Exception $e) {
            error_log("Error al obtener facturas: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Procesar archivo CSV para comercios y facturas
     * @param string $file_path Ruta del archivo CSV
     * @param string $tipo_carga Tipo de carga: 'nueva' o 'existente'
     * @param string $nombre_archivo Nombre del archivo (para carga nueva)
     * @return array Resultado del procesamiento
     */
    public function procesarCSVComercioFactura($file_path, $tipo_carga = 'nueva', $nombre_archivo = '') {
        $resultado = [
            'success' => false,
            'total_filas' => 0,
            'comercios_creados' => 0,
            'facturas_creadas' => 0,
            'errores' => [],
            'mensaje' => '',
            'tipo_carga' => $tipo_carga,
            'nombre_archivo' => $nombre_archivo
        ];

        try {
            // Leer archivo CSV
            $datos_csv = $this->leerCSV($file_path);
            if (!$datos_csv) {
                $resultado['errores'][] = 'Error al leer el archivo CSV';
                return $resultado;
            }

            $resultado['total_filas'] = count($datos_csv);
            error_log("CoordinadorController: Procesando {$resultado['total_filas']} filas del CSV");

            // Si es carga nueva, crear la base en bases_comercios
            $base_id = null;
            if ($tipo_carga === 'nueva') {
                if (empty($nombre_archivo)) {
                    $resultado['errores'][] = 'El nombre del archivo es requerido para carga nueva';
                    return $resultado;
                }
                
                // Crear nueva base en bases_comercios
                $conn = getDBConnection();
                $query = "INSERT INTO bases_comercios (nombre, descripcion, creado_por, estado) VALUES (?, ?, ?, 'activo')";
                $stmt = $conn->prepare($query);
                $descripcion = "Base creada desde archivo CSV: {$nombre_archivo}";
                $creado_por = $_SESSION['usuario_id'] ?? $_SESSION['cedula'] ?? 'sistema';
                
                if ($stmt->execute([$nombre_archivo, $descripcion, $creado_por])) {
                    $base_id = $conn->lastInsertId();
                    $resultado['base_id'] = $base_id;
                    error_log("CoordinadorController: Base creada en bases_comercios - ID: {$base_id}, Nombre: {$nombre_archivo}");
                } else {
                    $resultado['errores'][] = 'Error al crear la base de datos';
                    error_log("CoordinadorController: Error al crear base - " . implode(', ', $stmt->errorInfo()));
                    return $resultado;
                }
            } elseif ($tipo_carga === 'existente') {
                // Para carga existente, necesitaríamos recibir el base_id
                // Por ahora, si no se recibe, no asociamos a ninguna base
                $base_id = null;
            }

            // Procesar datos del CSV
            $comercios_procesados = [];
            $facturas_procesadas = 0;

            foreach ($datos_csv as $fila) {
                try {
                    // Procesar comercio
                    $nit_cxc = trim($fila['nit_cxc']);
                    $nombre_comercio = trim($fila['nombre_comercio']);
                    $cel = trim($fila['cel']);
                    $email = trim($fila['email']);

                    // Verificar si el comercio ya existe
                    $comercio_existente = $this->comercio_model->obtenerPorNit($nit_cxc);
                    
                    if (!$comercio_existente) {
                        // Crear nuevo comercio
                        $datos_comercio = [
                            'nit_cxc' => $nit_cxc,
                            'nombre_comercio' => $nombre_comercio,
                            'cel' => $cel,
                            'email' => $email,
                            'estado' => 'activo'
                        ];

                        // Agregar base_id si existe (para carga nueva)
                        if ($base_id) {
                            $datos_comercio['base_id'] = $base_id;
                        }
                        
                        $comercio_id = $this->comercio_model->crear($datos_comercio);
                        if ($comercio_id) {
                            $comercios_procesados[$nit_cxc] = $comercio_id;
                            $resultado['comercios_creados']++;
                            error_log("CoordinadorController: Comercio creado - NIT: {$nit_cxc}, ID: {$comercio_id}, Base ID: " . ($base_id ?? 'N/A'));
                        } else {
                            $resultado['errores'][] = "Error al crear comercio: {$nombre_comercio} (NIT: {$nit_cxc})";
                            continue;
                        }
                    } else {
                        $comercios_procesados[$nit_cxc] = $comercio_existente['id'];
                    }

                    // Procesar factura
                    $numero_factura = trim($fila['numero_factura']);
                    $dias_mora = (int)$fila['dias_mora_factura'];
                    $franja = trim($fila['franja']);
                    $valor_factura = (float)$fila['valor_factura'];

                    // Verificar si la factura ya existe
                    $factura_existente = $this->factura_model->obtenerPorNumero($numero_factura);
                    
                    if (!$factura_existente) {
                        // Crear nueva factura
                        $datos_factura = [
                            'numero_factura' => $numero_factura,
                            'comercio_id' => $comercios_procesados[$nit_cxc],
                            'dias_mora_factura' => $dias_mora,
                            'franja' => $franja,
                            'valor_factura' => $valor_factura,
                            'estado' => $dias_mora <= 0 ? 'vigente' : 'vencida'
                        ];

                        $factura_id = $this->factura_model->crear($datos_factura);
                        if ($factura_id) {
                            $facturas_procesadas++;
                            $resultado['facturas_creadas']++;
                            error_log("CoordinadorController: Factura creada - Número: {$numero_factura}, Comercio: {$nombre_comercio}");
                        } else {
                            $resultado['errores'][] = "Error al crear factura: {$numero_factura}";
                        }
                    } else {
                        $resultado['errores'][] = "Factura ya existe: {$numero_factura}";
                    }

                } catch (Exception $e) {
                    $resultado['errores'][] = "Error procesando fila: " . $e->getMessage();
                    error_log("CoordinadorController: Error en fila - " . $e->getMessage());
                }
            }

            // Actualizar estadísticas de la base si se creó una nueva
            if ($base_id && ($resultado['comercios_creados'] > 0 || $resultado['facturas_creadas'] > 0)) {
                $conn = getDBConnection();
                
                // Contar comercios en la base
                $query = "SELECT COUNT(*) as total FROM comercio WHERE base_id = ?";
                $stmt = $conn->prepare($query);
                $stmt->execute([$base_id]);
                $total_comercios = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
                
                // Contar facturas en la base (a través de comercios)
                $query = "SELECT COUNT(*) as total FROM factura f 
                         INNER JOIN comercio c ON f.comercio_id = c.id 
                         WHERE c.base_id = ?";
                $stmt = $conn->prepare($query);
                $stmt->execute([$base_id]);
                $total_facturas = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
                
                // Calcular valor total de facturas
                $query = "SELECT COALESCE(SUM(f.valor_factura), 0) as total FROM factura f 
                         INNER JOIN comercio c ON f.comercio_id = c.id 
                         WHERE c.base_id = ?";
                $stmt = $conn->prepare($query);
                $stmt->execute([$base_id]);
                $valor_total = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
                
                // Actualizar base
                $query = "UPDATE bases_comercios SET 
                         total_comercios = ?, 
                         total_facturas = ?, 
                         valor_total = ?,
                         fecha_actualizacion = NOW()
                         WHERE id = ?";
                $stmt = $conn->prepare($query);
                $stmt->execute([$total_comercios, $total_facturas, $valor_total, $base_id]);
                
                error_log("CoordinadorController: Estadísticas de base actualizadas - ID: {$base_id}, Comercios: {$total_comercios}, Facturas: {$total_facturas}");
            }

            // Registrar actividad en historial
            $this->registrarHistorialCarga($nombre_archivo, $resultado);

            // Determinar éxito
            if ($resultado['comercios_creados'] > 0 || $resultado['facturas_creadas'] > 0) {
                $resultado['success'] = true;
                if ($tipo_carga === 'nueva' && $base_id) {
                    $resultado['mensaje'] = "Base nueva creada exitosamente. Comercios: {$resultado['comercios_creados']}, Facturas: {$resultado['facturas_creadas']}";
                } else {
                    $resultado['mensaje'] = "Procesamiento completado. Comercios: {$resultado['comercios_creados']}, Facturas: {$resultado['facturas_creadas']}";
                }
            } else {
                $resultado['mensaje'] = "No se procesaron datos válidos";
                // Si se creó una base pero no hay datos, eliminar la base vacía
                if ($base_id) {
                    try {
                        $conn = getDBConnection();
                        $query = "DELETE FROM bases_comercios WHERE id = ?";
                        $stmt = $conn->prepare($query);
                        $stmt->execute([$base_id]);
                        error_log("CoordinadorController: Base vacía eliminada - ID: {$base_id}");
                    } catch (Exception $e) {
                        error_log("CoordinadorController: Error al eliminar base vacía - " . $e->getMessage());
                    }
                }
            }

            error_log("CoordinadorController: Procesamiento completado - Éxito: " . ($resultado['success'] ? 'Sí' : 'No'));

        } catch (Exception $e) {
            $resultado['errores'][] = "Error general: " . $e->getMessage();
            error_log("CoordinadorController: Error general - " . $e->getMessage());
        }

        return $resultado;
    }

    /**
     * Leer archivo CSV y convertir a array
     * @param string $file_path Ruta del archivo
     * @return array|false Datos del CSV o false en caso de error
     */
    private function leerCSV($file_path) {
        try {
            $datos = [];
            $handle = fopen($file_path, 'r');
            
            if ($handle === false) {
                return false;
            }

            // Leer encabezados
            $encabezados = fgetcsv($handle);
            if (!$encabezados) {
                fclose($handle);
                return false;
            }

            // Normalizar encabezados (eliminar BOM y espacios)
            $encabezados_normalizados = array_map(function($header) {
                // Eliminar BOM UTF-8 y espacios
                $header = trim($header, "\xEF\xBB\xBF \t\n\r\0\x0B");
                return $header;
            }, $encabezados);
            
            // Leer datos
            while (($fila = fgetcsv($handle)) !== false) {
                if (count($fila) >= 7) { // Verificar que tenga al menos 7 columnas
                    $fila_normalizada = [];
                    foreach ($fila as $index => $valor) {
                        $clave = $encabezados_normalizados[$index] ?? "columna_{$index}";
                        $fila_normalizada[$clave] = trim($valor);
                    }
                    
                    // Mapear campos según el formato esperado
                    $datos[] = [
                        'nit_cxc' => $fila_normalizada[' Nit CXC'] ?? $fila_normalizada['Nit CXC '] ?? $fila_normalizada['Nit CXC'] ?? $fila_normalizada['nit_cxc'] ?? '',
                        'numero_factura' => $fila_normalizada['NUMERO FACTURA'] ?? $fila_normalizada['numero_factura'] ?? '',
                        'nombre_comercio' => $fila_normalizada['Nombre del comercio'] ?? $fila_normalizada['nombre_comercio'] ?? '',
                        'dias_mora_factura' => $fila_normalizada['Dias de Mora Factura'] ?? $fila_normalizada['dias_mora_factura'] ?? 0,
                        'valor_factura' => $fila_normalizada['Valor de Factura por Pagar'] ?? $fila_normalizada['Valor de Factura por Pagar '] ?? $fila_normalizada['valor_factura'] ?? 0,
                        'franja' => $fila_normalizada['FRANJA'] ?? $fila_normalizada['franja'] ?? '',
                        'cel' => $fila_normalizada['CEL'] ?? $fila_normalizada['cel'] ?? '',
                        'email' => $fila_normalizada['MAIL'] ?? $fila_normalizada['email'] ?? ''
                    ];
                }
            }

            fclose($handle);
            return $datos;
        } catch (Exception $e) {
            error_log("CoordinadorController: Error al leer CSV - " . $e->getMessage());
            return false;
        }
    }

    /**
     * Validar archivo CSV
     * @param string $file_path Ruta del archivo
     * @return array Resultado de la validación
     */
    public function validarCSV($file_path) {
        $resultado = [
            'success' => false,
            'total_filas' => 0,
            'errores' => [],
            'preview' => []
        ];

        try {
            $datos = $this->leerCSV($file_path);
            if (!$datos) {
                $resultado['errores'][] = 'Error al leer el archivo CSV';
                return $resultado;
            }

            $resultado['total_filas'] = count($datos);
            $resultado['success'] = true;

            // Mostrar preview de las primeras 5 filas
            $resultado['preview'] = array_slice($datos, 0, 5);

            // Validar estructura básica
            $campos_requeridos = ['nit_cxc', 'numero_factura', 'nombre_comercio', 'franja'];
            foreach ($campos_requeridos as $campo) {
                $fila_vacia = false;
                foreach ($datos as $fila) {
                    if (empty($fila[$campo])) {
                        $fila_vacia = true;
                        break;
                    }
                }
                if ($fila_vacia) {
                    $resultado['errores'][] = "Campo requerido '{$campo}' tiene valores vacíos";
                }
            }

        } catch (Exception $e) {
            $resultado['errores'][] = "Error de validación: " . $e->getMessage();
        }

        return $resultado;
    }

    /**
     * Generar plantilla CSV
     * @return string Contenido de la plantilla
     */
    public function generarPlantilla() {
        $campos = [
            'Nit CXC',
            'NUMERO FACTURA', 
            'Nombre del comercio',
            'Dias de Mora Factura',
            'Valor de Factura por Pagar',
            'FRANJA',
            'CEL',
            'MAIL'
        ];

        $ejemplo = [
            '901327994',
            'CBFE8968268',
            'CALMM S A S',
            '299',
            '7350307',
            '7. De 181 a 360 Dias',
            '3052982232',
            'andrea.rojas@saana.com.co'
        ];

        $contenido = implode(',', $campos) . "\n";
        $contenido .= implode(',', $ejemplo) . "\n";

        return $contenido;
    }

    /**
     * Registrar carga CSV en historial
     * @param string $nombre_archivo
     * @param array $resultado
     */
    private function registrarHistorialCarga($nombre_archivo, $resultado) {
        try {
            $datos_historial = [
                'tipo_actividad' => 'carga_csv',
                'descripcion' => "Carga CSV de comercios y facturas: {$nombre_archivo}",
                'archivo_tarea' => $nombre_archivo,
                'usuario_id' => $_SESSION['usuario_id'] ?? 'sistema',
                'base_id' => null,
                'estado' => $resultado['success'] ? 'exitoso' : 'error',
                'detalles' => json_encode([
                    'total_filas' => $resultado['total_filas'],
                    'comercios_creados' => $resultado['comercios_creados'],
                    'facturas_creadas' => $resultado['facturas_creadas'],
                    'errores' => count($resultado['errores'])
                ])
            ];
            
            $this->historial_model->registrar($datos_historial);
        } catch (Exception $e) {
            error_log("CoordinadorController: Error al registrar historial de carga - " . $e->getMessage());
        }
    }

    /**
     * Obtener facturas por comercio
     * @param int $comercio_id
     * @param string|null $estado
     * @return array
     */
    public function obtenerFacturasPorComercio($comercio_id, $estado = null) {
        try {
            return $this->factura_model->obtenerPorComercio($comercio_id, $estado);
        } catch (Exception $e) {
            error_log("Error al obtener facturas por comercio: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Buscar comercios por término
     * @param string $termino
     * @return array
     */
    public function buscarComercios($termino) {
        try {
            return $this->comercio_model->buscarPorNombre($termino);
        } catch (Exception $e) {
            error_log("Error al buscar comercios: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener facturas con mayor mora
     * @param int $limite
     * @return array
     */
    public function obtenerFacturasMayorMora($limite = 10) {
        try {
            return $this->factura_model->obtenerMayorMora($limite);
        } catch (Exception $e) {
            error_log("Error al obtener facturas con mayor mora: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener facturas por franja de mora
     * @param string $franja
     * @param int|null $limite
     * @return array
     */
    public function obtenerFacturasPorFranja($franja, $limite = null) {
        try {
            return $this->factura_model->obtenerPorFranja($franja, $limite);
        } catch (Exception $e) {
            error_log("Error al obtener facturas por franja: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener bases de clientes (comercios)
     * @param string $coordinador_cedula
     * @return array
     */
    public function obtenerBases($coordinador_cedula) {
        try {
            $conn = getDBConnection();
            $query = "SELECT b.id,
                        b.nombre,
                        b.fecha_creacion,
                        COUNT(DISTINCT c.id) as total_clientes,
                        b.estado
                     FROM bases_comercios b
                     LEFT JOIN comercio c ON b.id = c.base_id
                     WHERE b.estado = 'activo'
                     GROUP BY b.id, b.nombre, b.fecha_creacion, b.estado
                     ORDER BY b.fecha_creacion DESC";
            
            $stmt = $conn->prepare($query);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Error al obtener bases: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener estadísticas de bases
     * @return array
     */
    public function obtenerEstadisticasBases() {
        try {
            $conn = getDBConnection();
            
            // Contar total de bases activas
            $query = "SELECT COUNT(*) as total_bases FROM bases_comercios WHERE estado = 'activo'";
            $stmt = $conn->prepare($query);
            $stmt->execute();
            $total_bases = $stmt->fetch(PDO::FETCH_ASSOC)['total_bases'] ?? 0;
            
            // Contar bases activas (también total_bases en este caso)
            $bases_activas = $total_bases;
            
            // Contar clientes (comercios) totales en todas las bases
            $query = "SELECT COUNT(DISTINCT c.id) as total_clientes 
                     FROM comercio c
                     INNER JOIN bases_comercios b ON c.base_id = b.id
                     WHERE b.estado = 'activo'";
            $stmt = $conn->prepare($query);
            $stmt->execute();
            $total_clientes = $stmt->fetch(PDO::FETCH_ASSOC)['total_clientes'] ?? 0;
            
            return [
                'success' => true,
                'total_bases' => $total_bases,
                'bases_activas' => $bases_activas,
                'total_clientes' => $total_clientes
            ];
        } catch (Exception $e) {
            error_log("Error al obtener estadísticas de bases: " . $e->getMessage());
            return [
                'success' => false,
                'total_bases' => 0,
                'bases_activas' => 0,
                'total_clientes' => 0
            ];
        }
    }

    /**
     * Obtener estadísticas de tareas
     * @param string $coordinador_cedula
     * @return array
     */
    public function obtenerEstadisticasTareasCompletas($coordinador_cedula) {
        try {
            $tareas = $this->asignacion_asesor_model->obtenerPorCoordinador($coordinador_cedula);
            $total_tareas = count($tareas);
            
            $estados = [
                'pendiente' => 0,
                'en_progreso' => 0,
                'completada' => 0,
                'cancelada' => 0
            ];
            
            foreach ($tareas as $tarea) {
                $estado = $tarea['estado'] ?? 'pendiente';
                if (isset($estados[$estado])) {
                    $estados[$estado]++;
                }
            }
            
            return [
                'success' => true,
                'total_tareas' => $total_tareas,
                'tareas_pendientes' => $estados['pendiente'],
                'tareas_en_progreso' => $estados['en_progreso'],
                'tareas_completadas' => $estados['completada'],
                'tareas_canceladas' => $estados['cancelada']
            ];
        } catch (Exception $e) {
            error_log("Error al obtener estadísticas de tareas: " . $e->getMessage());
            return [
                'success' => false,
                'total_tareas' => 0,
                'tareas_pendientes' => 0,
                'tareas_en_progreso' => 0,
                'tareas_completadas' => 0,
                'tareas_canceladas' => 0
            ];
        }
    }

    /**
     * Obtener asesores asignados al coordinador con estadísticas reales
     * @param string $coordinador_cedula
     * @return array
     */
    public function obtenerAsesores($coordinador_cedula) {
        try {
            $asesores_base = $this->asignacion_model->obtenerAsesoresPorCoordinador($coordinador_cedula);
            $conn = getDBConnection();
            
            $asesores_con_stats = [];
            
            foreach ($asesores_base as $asesor) {
                $asesor_cedula = $asesor['cedula'];
                
                // Contar comercios asignados en tareas pendientes/en_progreso
                $query = "SELECT COUNT(DISTINCT JSON_EXTRACT(aa.clientes_asignados, '$.clientes[*].id')) as asignados
                         FROM asignaciones_asesores aa
                         WHERE aa.asesor_cedula = ?
                         AND aa.estado IN ('pendiente', 'en_progreso')
                         AND JSON_VALID(aa.clientes_asignados) = 1";
                $stmt = $conn->prepare($query);
                $stmt->execute([$asesor_cedula]);
                $clientes_asignados = $stmt->fetch(PDO::FETCH_ASSOC)['asignados'] ?? 0;
                
                // Contar comercios gestionados (con gestiones)
                // Usar comercio_id si existe, sino usar cliente_id (que puede ser id de comercio)
                $query = "SELECT COUNT(DISTINCT COALESCE(g.comercio_id, g.cliente_id)) as gestionados
                         FROM gestiones g
                         WHERE g.asesor_cedula = ?
                         AND (g.comercio_id IS NOT NULL OR g.cliente_id IS NOT NULL)";
                $stmt = $conn->prepare($query);
                $stmt->execute([$asesor_cedula]);
                $clientes_gestionados = $stmt->fetch(PDO::FETCH_ASSOC)['gestionados'] ?? 0;
                
                // Obtener última actividad (la tabla gestiones usa fecha_creacion)
                $query = "SELECT MAX(fecha_creacion) as ultima_actividad
                         FROM gestiones
                         WHERE asesor_cedula = ?";
                $stmt = $conn->prepare($query);
                $stmt->execute([$asesor_cedula]);
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                $ultima_actividad = $result['ultima_actividad'] ?? null;
                
                $asesores_con_stats[] = array_merge($asesor, [
                    'clientes_asignados' => $clientes_asignados,
                    'clientes_gestionados' => $clientes_gestionados,
                    'ultima_actividad' => $ultima_actividad
                ]);
            }
            
            return $asesores_con_stats;
        } catch (Exception $e) {
            error_log("Error al obtener asesores con estadísticas: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener detalles completos de un asesor
     * @param string $asesor_cedula
     * @param string $coordinador_cedula
     * @return array
     */
    public function obtenerDetallesAsesor($asesor_cedula, $coordinador_cedula) {
        try {
            $conn = getDBConnection();
            
            // Verificar que el asesor pertenece al coordinador
            $asesores = $this->asignacion_model->obtenerAsesoresPorCoordinador($coordinador_cedula);
            $asesor_valido = false;
            $asesor_info = null;
            
            foreach ($asesores as $asesor) {
                if ($asesor['cedula'] === $asesor_cedula) {
                    $asesor_valido = true;
                    $asesor_info = $asesor;
                    break;
                }
            }
            
            if (!$asesor_valido) {
                return [
                    'success' => false,
                    'message' => 'Asesor no encontrado o no asignado a este coordinador'
                ];
            }
            
            // Contar comercios asignados
            $query = "SELECT COUNT(DISTINCT JSON_EXTRACT(aa.clientes_asignados, '$.clientes[*].id')) as asignados
                     FROM asignaciones_asesores aa
                     WHERE aa.asesor_cedula = ?
                     AND aa.estado IN ('pendiente', 'en_progreso')
                     AND JSON_VALID(aa.clientes_asignados) = 1";
            $stmt = $conn->prepare($query);
            $stmt->execute([$asesor_cedula]);
            $clientes_asignados = $stmt->fetch(PDO::FETCH_ASSOC)['asignados'] ?? 0;
            
            // Contar comercios gestionados
            // Usar comercio_id si existe, sino usar cliente_id (que puede ser id de comercio)
            $query = "SELECT COUNT(DISTINCT COALESCE(g.comercio_id, g.cliente_id)) as gestionados
                     FROM gestiones g
                     WHERE g.asesor_cedula = ?
                     AND (g.comercio_id IS NOT NULL OR g.cliente_id IS NOT NULL)";
            $stmt = $conn->prepare($query);
            $stmt->execute([$asesor_cedula]);
            $clientes_gestionados = $stmt->fetch(PDO::FETCH_ASSOC)['gestionados'] ?? 0;
            
            // Obtener últimas gestiones (usando comercio si existe, sino cliente_id como id de comercio)
            // La tabla gestiones usa fecha_creacion, no fecha_gestion
            $query = "SELECT g.*, 
                     COALESCE(c.nombre_comercio, c2.nombre_comercio) as comercio_nombre,
                     COALESCE(c.nit_cxc, c2.nit_cxc) as comercio_nit,
                     COALESCE(g.comercio_id, g.cliente_id, c.id, c2.id) as comercio_id_real
                     FROM gestiones g
                     LEFT JOIN comercio c ON g.comercio_id = c.id
                     LEFT JOIN comercio c2 ON g.cliente_id = c2.id
                     WHERE g.asesor_cedula = ?
                     ORDER BY g.fecha_creacion DESC
                     LIMIT 50";
            $stmt = $conn->prepare($query);
            $stmt->execute([$asesor_cedula]);
            $gestiones = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Formatear gestiones con información del comercio
            $gestiones_formateadas = [];
            foreach ($gestiones as $gestion) {
                $comercio_id = $gestion['comercio_id_real'];
                // Si aún no tenemos nombre, obtenerlo del comercio
                if (empty($gestion['comercio_nombre']) && $comercio_id) {
                    $query_comercio = "SELECT nombre_comercio, nit_cxc FROM comercio WHERE id = ?";
                    $stmt_comercio = $conn->prepare($query_comercio);
                    $stmt_comercio->execute([$comercio_id]);
                    $comercio_data = $stmt_comercio->fetch(PDO::FETCH_ASSOC);
                    if ($comercio_data) {
                        $gestion['comercio_nombre'] = $comercio_data['nombre_comercio'];
                        $gestion['comercio_nit'] = $comercio_data['nit_cxc'];
                    }
                }
                
                $gestiones_formateadas[] = array_merge($gestion, [
                    'cliente_info' => [
                        'id' => $comercio_id,
                        'nombre' => $gestion['comercio_nombre'] ?? 'N/A',
                        'identificacion' => $gestion['comercio_nit'] ?? 'N/A'
                    ]
                ]);
            }
            
            // Obtener última actividad (la tabla gestiones usa fecha_creacion)
            $query = "SELECT MAX(fecha_creacion) as ultima_actividad
                     FROM gestiones
                     WHERE asesor_cedula = ?";
            $stmt = $conn->prepare($query);
            $stmt->execute([$asesor_cedula]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $ultima_actividad = $result['ultima_actividad'] ?? null;
            
            return [
                'success' => true,
                'asesor' => array_merge($asesor_info, [
                    'clientes_asignados' => $clientes_asignados,
                    'clientes_gestionados' => $clientes_gestionados,
                    'ultima_actividad' => $ultima_actividad
                ]),
                'gestiones' => $gestiones_formateadas
            ];
        } catch (Exception $e) {
            error_log("Error al obtener detalles del asesor: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al obtener detalles: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Obtener clientes disponibles (no asignados) de una base
     * @param int $base_id
     * @return array
     */
    public function obtenerClientesDisponibles($base_id) {
        try {
            $conn = getDBConnection();
            
            // Obtener total de clientes en la base (activos)
            $query = "SELECT COUNT(*) as total FROM comercio WHERE base_id = ? AND estado = 'activo'";
            $stmt = $conn->prepare($query);
            $stmt->execute([$base_id]);
            $total = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
            
            // Obtener todos los IDs de clientes ya asignados en tareas pendientes o en progreso
            $query = "SELECT clientes_asignados 
                     FROM asignaciones_asesores 
                     WHERE estado IN ('pendiente', 'en_progreso')
                     AND clientes_asignados IS NOT NULL
                     AND JSON_VALID(clientes_asignados) = 1";
            $stmt = $conn->prepare($query);
            $stmt->execute();
            $asignaciones = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            // Extraer todos los IDs de clientes asignados
            $clientes_asignados_ids = [];
            foreach ($asignaciones as $asignacion_json) {
                $asignacion = json_decode($asignacion_json, true);
                if (isset($asignacion['clientes']) && is_array($asignacion['clientes'])) {
                    foreach ($asignacion['clientes'] as $cliente) {
                        if (isset($cliente['id'])) {
                            $clientes_asignados_ids[] = $cliente['id'];
                        }
                    }
                }
            }
            
            // Contar clientes asignados de esta base específica
            $clientes_asignados_base = 0;
            if (!empty($clientes_asignados_ids)) {
                $placeholders = str_repeat('?,', count($clientes_asignados_ids) - 1) . '?';
                $query = "SELECT COUNT(*) as asignados
                         FROM comercio 
                         WHERE base_id = ? 
                         AND id IN ($placeholders)";
                $params = array_merge([$base_id], $clientes_asignados_ids);
                $stmt = $conn->prepare($query);
                $stmt->execute($params);
                $clientes_asignados_base = $stmt->fetch(PDO::FETCH_ASSOC)['asignados'] ?? 0;
            }
            
            // Calcular disponibles (total - asignados)
            $disponibles = max(0, $total - $clientes_asignados_base);
            
            return [
                'success' => true,
                'total_clientes' => $total,
                'clientes_asignados' => $clientes_asignados_base,
                'clientes_disponibles' => $disponibles
            ];
        } catch (Exception $e) {
            error_log("Error al obtener clientes disponibles: " . $e->getMessage());
            return [
                'success' => false,
                'total_clientes' => 0,
                'clientes_asignados' => 0,
                'clientes_disponibles' => 0
            ];
        }
    }

    /**
     * Crear asignación de clientes a asesor
     * @param array $datos_asignacion
     * @return array
     */
    public function crearAsignacionClientes($datos_asignacion) {
        try {
            $base_id = $datos_asignacion['base_id'] ?? null;
            $asesor_cedula = $datos_asignacion['asesor_cedula'] ?? null;
            $coordinador_cedula = $datos_asignacion['coordinador_cedula'] ?? null;
            // Forzar entero para uso en LIMIT y evitar marcador parametrizado
            $cantidad_clientes = isset($datos_asignacion['cantidad_clientes']) ? (int)$datos_asignacion['cantidad_clientes'] : 0;
            
            if (!$base_id || !$asesor_cedula || !$coordinador_cedula || $cantidad_clientes <= 0) {
                return [
                    'success' => false,
                    'message' => 'Datos incompletos para la asignación'
                ];
            }
            
            // Obtener clientes disponibles sin asignar
            $conn = getDBConnection();
            
            // Obtener todos los IDs de clientes ya asignados
            $query = "SELECT clientes_asignados 
                     FROM asignaciones_asesores 
                     WHERE estado IN ('pendiente', 'en_progreso')
                     AND clientes_asignados IS NOT NULL
                     AND JSON_VALID(clientes_asignados) = 1";
            $stmt = $conn->prepare($query);
            $stmt->execute();
            $asignaciones = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            // Extraer todos los IDs de clientes asignados
            $clientes_asignados_ids = [];
            foreach ($asignaciones as $asignacion_json) {
                $asignacion = json_decode($asignacion_json, true);
                if (isset($asignacion['clientes']) && is_array($asignacion['clientes'])) {
                    foreach ($asignacion['clientes'] as $cliente) {
                        if (isset($cliente['id'])) {
                            $clientes_asignados_ids[] = $cliente['id'];
                        }
                    }
                }
            }
            
            // Obtener IDs de clientes disponibles (no asignados)
            // Asegurar que cantidad_clientes sea un entero para usar en LIMIT
            $cantidad_clientes = (int)$cantidad_clientes;
            
            if (!empty($clientes_asignados_ids)) {
                // Crear placeholders para NOT IN
                $placeholders = str_repeat('?,', count($clientes_asignados_ids) - 1) . '?';
                $query = "SELECT c.id 
                         FROM comercio c
                         WHERE c.base_id = ?
                         AND c.estado = 'activo'
                         AND c.id NOT IN ($placeholders)
                         LIMIT $cantidad_clientes";
                $params = array_merge([$base_id], $clientes_asignados_ids);
            } else {
                $query = "SELECT c.id 
                         FROM comercio c
                         WHERE c.base_id = ?
                         AND c.estado = 'activo'
                         LIMIT $cantidad_clientes";
                $params = [$base_id];
            }
            
            $stmt = $conn->prepare($query);
            $stmt->execute($params);
            $clientes_ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            if (count($clientes_ids) < $cantidad_clientes) {
                return [
                    'success' => false,
                    'message' => 'No hay suficientes clientes disponibles. Disponibles: ' . count($clientes_ids)
                ];
            }
            
            // Formatear clientes asignados como JSON
            $clientes_asignados = ['clientes' => array_map(function($id) {
                return ['id' => $id];
            }, $clientes_ids)];
            
            // Crear la asignación
            $datos_tarea = [
                'coordinador_cedula' => $coordinador_cedula,
                'asesor_cedula' => $asesor_cedula,
                'estado' => 'pendiente',
                'clientes_asignados' => json_encode($clientes_asignados),
                'base_id' => $base_id
            ];
            
            return $this->crearTarea($datos_tarea);
            
        } catch (Exception $e) {
            error_log("Error al crear asignación de clientes: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al crear asignación: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Obtener asignaciones existentes para un coordinador
     * @param string $coordinador_cedula
     * @return array
     */
    public function obtenerAsignacionesExistentes($coordinador_cedula) {
        try {
            return $this->obtenerTareas($coordinador_cedula);
        } catch (Exception $e) {
            error_log("Error al obtener asignaciones existentes: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener clientes de una base
     * @param int $base_id
     * @return array
     */
    public function obtenerClientesPorBase($base_id) {
        try {
            $conn = getDBConnection();
            $query = "SELECT c.id, c.nit_cxc, c.nombre_comercio, c.cel, c.email, c.estado
                     FROM comercio c
                     WHERE c.base_id = ?
                     ORDER BY c.nombre_comercio ASC";
            
            $stmt = $conn->prepare($query);
            $stmt->execute([$base_id]);
            $clientes = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            return [
                'success' => true,
                'clientes' => $clientes
            ];
        } catch (Exception $e) {
            error_log("Error al obtener clientes por base: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al obtener clientes: ' . $e->getMessage(),
                'clientes' => []
            ];
        }
    }

    /**
     * Guardar acceso de asesores a una base
     * @param array $datos_acceso
     * @return array
     */
    public function guardarAccesoBase($datos_acceso) {
        try {
            $base_id = $datos_acceso['base_id'] ?? null;
            $asesores = $datos_acceso['asesores'] ?? [];
            
            error_log("guardarAccesoBase - Datos recibidos: " . json_encode($datos_acceso));
            
            if (!$base_id) {
                error_log("guardarAccesoBase - Error: base_id no proporcionado");
                return [
                    'success' => false,
                    'message' => 'ID de base no proporcionado'
                ];
            }
            
            // Asegurar que asesores sea un array
            if (!is_array($asesores)) {
                if (is_string($asesores)) {
                    $asesores = json_decode($asesores, true);
                    if ($asesores === null) {
                        // Si falla el decode, intentar como string simple
                        $asesores = [$asesores];
                    }
                } else {
                    $asesores = [];
                }
            }
            
            // Filtrar valores vacíos
            $asesores = array_filter($asesores, function($a) {
                return !empty($a);
            });
            
            error_log("guardarAccesoBase - Base ID: {$base_id}, Asesores procesados: " . json_encode($asesores));
            
            $conn = getDBConnection();
            
            // Usar siempre asignaciones_base_comercios (la tabla asignaciones_base fue eliminada por ser obsoleta)
            $tabla_nombre = 'asignaciones_base_comercios';
            
            // Verificar que la tabla existe
            $query = "SHOW TABLES LIKE '{$tabla_nombre}'";
            $stmt = $conn->prepare($query);
            $stmt->execute();
            $tabla_existe = $stmt->rowCount() > 0;
            
            if (!$tabla_existe) {
                error_log("guardarAccesoBase - ERROR: La tabla {$tabla_nombre} no existe");
                return [
                    'success' => false,
                    'message' => "La tabla {$tabla_nombre} no existe. Ejecute el script SQL para crearla."
                ];
            }
            
            error_log("guardarAccesoBase - Usando tabla: {$tabla_nombre}");
            
            // Primero, desactivar todos los accesos existentes de esta base
            $query = "UPDATE {$tabla_nombre} 
                     SET estado = 'inactiva', fecha_actualizacion = NOW()
                     WHERE base_id = ?";
            $stmt = $conn->prepare($query);
            $stmt->execute([$base_id]);
            $desactivados = $stmt->rowCount();
            
            error_log("guardarAccesoBase - Accesos desactivados: {$desactivados}");
            
            // Si no hay asesores para activar, retornar aquí
            if (empty($asesores)) {
                error_log("guardarAccesoBase - No hay asesores para activar");
                return [
                    'success' => true,
                    'message' => "Se desactivaron todos los accesos a la base (no se seleccionaron asesores)"
                ];
            }
            
            // Luego, activar o crear los nuevos accesos
            $asesores_actualizados = 0;
            $errores = [];
            
            foreach ($asesores as $asesor_cedula) {
                try {
                    // Verificar que el asesor existe
                    $query = "SELECT cedula FROM usuarios WHERE cedula = ? AND rol = 'asesor'";
                    $stmt = $conn->prepare($query);
                    $stmt->execute([$asesor_cedula]);
                    $asesor_existe = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if (!$asesor_existe) {
                        error_log("guardarAccesoBase - Asesor {$asesor_cedula} no existe");
                        $errores[] = "Asesor {$asesor_cedula} no encontrado";
                        continue;
                    }
                    
                    // Verificar si ya existe el acceso
                    $query = "SELECT id FROM {$tabla_nombre} 
                             WHERE base_id = ? AND asesor_cedula = ?";
                    $stmt = $conn->prepare($query);
                    $stmt->execute([$base_id, $asesor_cedula]);
                    $existe = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($existe) {
                        // Actualizar a activa
                        $query = "UPDATE {$tabla_nombre} 
                                 SET estado = 'activa', fecha_actualizacion = NOW()
                                 WHERE id = ?";
                        $stmt = $conn->prepare($query);
                        $resultado = $stmt->execute([$existe['id']]);
                        error_log("guardarAccesoBase - Actualizado acceso para asesor {$asesor_cedula}: " . ($resultado ? 'OK' : 'ERROR'));
                    } else {
                        // Crear nuevo acceso
                        $query = "INSERT INTO {$tabla_nombre} (base_id, asesor_cedula, estado)
                                 VALUES (?, ?, 'activa')";
                        $stmt = $conn->prepare($query);
                        $resultado = $stmt->execute([$base_id, $asesor_cedula]);
                        error_log("guardarAccesoBase - Creado acceso para asesor {$asesor_cedula}: " . ($resultado ? 'OK' : 'ERROR'));
                    }
                    
                    $asesores_actualizados++;
                } catch (Exception $e) {
                    error_log("guardarAccesoBase - Error procesando asesor {$asesor_cedula}: " . $e->getMessage());
                    $errores[] = "Error con asesor {$asesor_cedula}: " . $e->getMessage();
                }
            }
            
            $mensaje = "Acceso otorgado a {$asesores_actualizados} asesor(es) exitosamente";
            if (!empty($errores)) {
                $mensaje .= ". Errores: " . implode(", ", $errores);
            }
            
            error_log("guardarAccesoBase - Resultado final: {$asesores_actualizados} asesores actualizados");
            
            return [
                'success' => true,
                'message' => $mensaje,
                'asesores_actualizados' => $asesores_actualizados,
                'errores' => $errores
            ];
        } catch (Exception $e) {
            error_log("Error al guardar acceso a base: " . $e->getMessage());
            error_log("Stack trace: " . $e->getTraceAsString());
            return [
                'success' => false,
                'message' => 'Error al guardar acceso: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Obtener asesores con acceso a una base
     * @param int $base_id
     * @return array
     */
    public function obtenerAsesoresConAccesoBase($base_id) {
        try {
            $conn = getDBConnection();
            
            // Usar siempre asignaciones_base_comercios (la tabla asignaciones_base fue eliminada)
            $tabla_nombre = 'asignaciones_base_comercios';
            
            $query = "SELECT ab.asesor_cedula, u.nombre_completo, u.usuario
                     FROM {$tabla_nombre} ab
                     INNER JOIN usuarios u ON ab.asesor_cedula = u.cedula
                     WHERE ab.base_id = ? AND ab.estado = 'activa'";
            
            $stmt = $conn->prepare($query);
            $stmt->execute([$base_id]);
            $asesores = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            return [
                'success' => true,
                'asesores' => $asesores
            ];
        } catch (Exception $e) {
            error_log("Error al obtener asesores con acceso: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al obtener asesores: ' . $e->getMessage(),
                'asesores' => []
            ];
        }
    }

    /**
     * Eliminar una base de datos
     * @param int $base_id
     * @return array
     */
    public function eliminarBase($base_id) {
        try {
            $conn = getDBConnection();
            
            // Verificar que la base existe
            $query = "SELECT nombre FROM bases_comercios WHERE id = ?";
            $stmt = $conn->prepare($query);
            $stmt->execute([$base_id]);
            $base = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$base) {
                return [
                    'success' => false,
                    'message' => 'Base no encontrada'
                ];
            }
            
            // Eliminar asignaciones de acceso (usar siempre asignaciones_base_comercios)
            $tabla_nombre = 'asignaciones_base_comercios';
            
            $query = "DELETE FROM {$tabla_nombre} WHERE base_id = ?";
            $stmt = $conn->prepare($query);
            $stmt->execute([$base_id]);
            
            // Eliminar facturas relacionadas (cascade desde comercio)
            // Eliminar comercios (que eliminará facturas por CASCADE)
            $query = "DELETE FROM comercio WHERE base_id = ?";
            $stmt = $conn->prepare($query);
            $stmt->execute([$base_id]);
            
            // Eliminar la base
            $query = "DELETE FROM bases_comercios WHERE id = ?";
            $stmt = $conn->prepare($query);
            $stmt->execute([$base_id]);
            
            // Registrar en historial
            $this->historial_model->registrar([
                'usuario_id' => $_SESSION['usuario_id'] ?? 'sistema',
                'tipo' => 'eliminar_base',
                'descripcion' => "Base '{$base['nombre']}' eliminada con todos sus clientes",
                'tabla_afectada' => 'bases_comercios',
                'registro_id' => $base_id
            ]);
            
            return [
                'success' => true,
                'message' => 'Base eliminada exitosamente'
            ];
        } catch (Exception $e) {
            error_log("Error al eliminar base: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al eliminar base: ' . $e->getMessage()
            ];
        }
    }


    /**
     * Obtener tareas del coordinador
     * @param string $coordinador_cedula
     * @return array
     */
    public function obtenerTareas($coordinador_cedula) {
        try {
            $resultado = $this->asignacion_asesor_model->obtenerPorCoordinador($coordinador_cedula);
            // Retornar array plano de asignaciones
            return $resultado['asignaciones'] ?? [];
        } catch (Exception $e) {
            error_log("Error al obtener tareas del coordinador: " . $e->getMessage());
            return [];
        }
    }




    /**
     * Generar reporte del coordinador
     * @param string $coordinador_cedula
     * @param string $tipo_reporte
     * @return array
     */
    public function generarReporte($coordinador_cedula, $tipo_reporte = 'general') {
        $estadisticas = $this->obtenerEstadisticas($coordinador_cedula);
        $asesores = $this->obtenerAsesores($coordinador_cedula);
        $comercios = $this->obtenerComercios($coordinador_cedula);
        $facturas = $this->obtenerFacturas($coordinador_cedula);
        
        return [
            'success' => true,
            'data' => [
                'estadisticas' => $estadisticas,
                'asesores' => $asesores,
                'comercios' => $comercios,
                'facturas' => $facturas,
                'fecha_generacion' => date('Y-m-d H:i:s'),
                'tipo_reporte' => $tipo_reporte
            ]
        ];
    }



    /**
     * Crear una nueva tarea para un asesor
     * @param array $datos_tarea
     * @return array
     */
    public function crearTarea($datos_tarea) {
        try {
            // Validar que el asesor esté asignado al coordinador
            $asesores = $this->asignacion_model->obtenerAsesoresPorCoordinador($datos_tarea['coordinador_cedula']);
            $asesor_valido = false;
            $asesor_nombre = '';
            
            foreach ($asesores as $asesor) {
                if ($asesor['cedula'] === $datos_tarea['asesor_cedula']) {
                    $asesor_valido = true;
                    $asesor_nombre = $asesor['nombre_completo'];
                    break;
                }
            }

            if (!$asesor_valido) {
                return [
                    'success' => false,
                    'message' => 'El asesor no está asignado a este coordinador'
                ];
            }

            $resultado = $this->asignacion_asesor_model->crear($datos_tarea);
            
            // Si la tarea se creó exitosamente, registrar en historial
            if ($resultado['success']) {
                $clientes_asignados = json_decode($datos_tarea['clientes_asignados'], true);
                $total_clientes = isset($clientes_asignados['clientes']) ? count($clientes_asignados['clientes']) : 0;
                
                $this->registrarHistorialActividad('asignacion_tarea', 
                    "Tarea asignada a {$asesor_nombre} con {$total_clientes} clientes", 
                    'Tarea de Asignación', 
                    null, 
                    'exitoso',
                    json_encode([
                        'asesor_cedula' => $datos_tarea['asesor_cedula'],
                        'asesor_nombre' => $asesor_nombre,
                        'total_clientes' => $total_clientes,
                        'estado' => $datos_tarea['estado']
                    ])
                );
            }
            
            return $resultado;

        } catch (Exception $e) {
            error_log("Error al crear tarea: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al crear tarea: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Actualizar una tarea existente
     * @param int $tarea_id
     * @param array $datos_actualizacion
     * @return array
     */
    public function actualizarTarea($tarea_id, $datos_actualizacion) {
        try {
            return $this->asignacion_asesor_model->actualizar($tarea_id, $datos_actualizacion);
        } catch (Exception $e) {
            error_log("Error al actualizar tarea: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al actualizar tarea: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Eliminar una tarea
     * @param int $tarea_id
     * @return array
     */
    public function eliminarTarea($tarea_id) {
        try {
            return $this->asignacion_asesor_model->eliminar($tarea_id);
        } catch (Exception $e) {
            error_log("Error al eliminar tarea: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al eliminar tarea: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Cambiar estado de una tarea
     * @param int $tarea_id
     * @param string $nuevo_estado
     * @param string $resultado Opcional
     * @return array
     */
    public function cambiarEstadoTarea($tarea_id, $nuevo_estado, $resultado = null) {
        try {
            return $this->asignacion_asesor_model->cambiarEstado($tarea_id, $nuevo_estado, $resultado);
        } catch (Exception $e) {
            error_log("Error al cambiar estado de tarea: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al cambiar estado: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Obtener estadísticas de tareas del coordinador
     * @param string $coordinador_cedula
     * @return array
     */
    public function obtenerEstadisticasTareas($coordinador_cedula) {
        try {
            return $this->asignacion_asesor_model->obtenerEstadisticas($coordinador_cedula);
        } catch (Exception $e) {
            error_log("Error al obtener estadísticas de tareas: " . $e->getMessage());
            return [
                'total_tareas' => 0,
                'tareas_pendientes' => 0,
                'tareas_en_progreso' => 0,
                'tareas_completadas' => 0,
                'tareas_canceladas' => 0,
                'tareas_pausadas' => 0,
                'tareas_vencidas' => 0,
                'tareas_por_vencer' => 0,
                'tiempo_promedio_minutos' => 0,
                'valor_total_logrado' => 0,
                'valor_total_objetivo' => 0
            ];
        }
    }

    /**
     * Obtener una tarea específica por ID
     * @param int $tarea_id
     * @return array|null
     */
    public function obtenerTareaPorId($tarea_id) {
        try {
            return $this->asignacion_asesor_model->obtenerPorId($tarea_id);
        } catch (Exception $e) {
            error_log("Error al obtener tarea por ID: " . $e->getMessage());
            return null;
        }
    }


    /**
     * Obtener todas las tareas asignadas por el coordinador
     * @param string $coordinador_cedula
     * @return array
     */
    public function obtenerTareasCoordinador($coordinador_cedula) {
        try {
            return $this->asignacion_asesor_model->obtenerPorCoordinador($coordinador_cedula);
        } catch (Exception $e) {
            error_log("Error al obtener tareas del coordinador: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error de base de datos: ' . $e->getMessage(),
                'asignaciones' => []
            ];
        }
    }
    
    /**
     * Completar una asignación de tarea
     */
    public function completarAsignacion($asignacion_id) {
        try {
            // Obtener información de la asignación antes de completarla
            $asignacion_info = $this->asignacion_asesor_model->obtenerPorId($asignacion_id);
            
            $resultado = $this->asignacion_asesor_model->completar($asignacion_id);
            
            // Si se completó exitosamente, registrar en historial
            if ($resultado['success'] && $asignacion_info['success']) {
                $asignacion = $asignacion_info['asignacion'];
                
                // Obtener nombre del asesor
                $query_asesor = "SELECT nombre_completo FROM usuarios WHERE cedula = ?";
                $stmt_asesor = getDBConnection()->prepare($query_asesor);
                $stmt_asesor->execute([$asignacion['asesor_cedula']]);
                $asesor = $stmt_asesor->fetch(PDO::FETCH_ASSOC);
                $asesor_nombre = $asesor ? $asesor['nombre_completo'] : 'Asesor';
                
                $this->registrarHistorialActividad('completar_tarea', 
                    "Tarea completada por {$asesor_nombre}", 
                    'Tarea Completada', 
                    null, 
                    'exitoso',
                    json_encode([
                        'asignacion_id' => $asignacion_id,
                        'asesor_cedula' => $asignacion['asesor_cedula'],
                        'asesor_nombre' => $asesor_nombre,
                        'fecha_completada' => date('Y-m-d H:i:s')
                    ])
                );
            }
            
            return $resultado;
        } catch (Exception $e) {
            error_log("Error al completar asignación: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error de base de datos: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Registrar actividad en el historial
     * @param string $tipo_actividad
     * @param string $descripcion
     * @param string $archivo_tarea
     * @param int $base_id
     * @param string $estado
     * @param string $detalles
     */
    private function registrarHistorialActividad($tipo_actividad, $descripcion, $archivo_tarea = '', $base_id = null, $estado = 'exitoso', $detalles = '') {
        try {
            require_once 'models/Historial.php';
            $historial_model = new Historial();
            
            $historial_data = [
                'tipo_actividad' => $tipo_actividad,
                'descripcion' => $descripcion,
                'archivo_tarea' => $archivo_tarea,
                'usuario_id' => $_SESSION['usuario_id'] ?? 'sistema',
                'base_id' => $base_id,
                'estado' => $estado,
                'detalles' => $detalles
            ];
            
            $historial_model->registrar($historial_data);
        } catch (Exception $e) {
            error_log("Error al registrar historial: " . $e->getMessage());
        }
    }

    
    
    /**
     * Generar reporte CSV de comercios
     * @return void
     */
    public function generarReporteComercios() {
        try {
            $comercios = $this->comercio_model->obtenerTodos();
            
            // Generar nombre del archivo
            $nombre_archivo = 'reporte_comercios_' . date('Y-m-d_His') . '.csv';
            
            // Configurar headers para descarga
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $nombre_archivo . '"');
            header('Pragma: no-cache');
            header('Expires: 0');
            
            // Abrir salida para CSV
            $output = fopen('php://output', 'w');
            
            // Agregar BOM para Excel
            fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
            
            // Encabezados del CSV
            $encabezados = [
                'ID',
                'NIT CXC',
                'Nombre del Comercio',
                'Celular',
                'Email',
                'Estado',
                'Fecha Creación',
                'Fecha Actualización'
            ];
            fputcsv($output, $encabezados);
            
            // Datos
            foreach ($comercios as $comercio) {
                fputcsv($output, [
                    $comercio['id'] ?? '',
                    $comercio['nit_cxc'] ?? '',
                    $comercio['nombre_comercio'] ?? '',
                    $comercio['cel'] ?? '',
                    $comercio['email'] ?? '',
                    $comercio['estado'] ?? '',
                    $comercio['fecha_creacion'] ?? '',
                    $comercio['fecha_actualizacion'] ?? ''
                ]);
            }
            
            fclose($output);
            exit();
            
        } catch (Exception $e) {
            error_log("Error al generar reporte de comercios: " . $e->getMessage());
            echo "Error al generar reporte: " . $e->getMessage();
        }
    }

    /**
     * Generar reporte CSV de facturas
     * @return void
     */
    public function generarReporteFacturas() {
        try {
            $facturas = $this->factura_model->obtenerTodos();
            
            // Generar nombre del archivo
            $nombre_archivo = 'reporte_facturas_' . date('Y-m-d_His') . '.csv';
            
            // Configurar headers para descarga
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $nombre_archivo . '"');
            header('Pragma: no-cache');
            header('Expires: 0');
            
            // Abrir salida para CSV
            $output = fopen('php://output', 'w');
            
            // Agregar BOM para Excel
            fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
            
            // Encabezados del CSV
            $encabezados = [
                'ID',
                'Número Factura',
                'Comercio ID',
                'Nombre Comercio',
                'Días Mora',
                'Franja',
                'Valor Factura',
                'Estado',
                'Fecha Creación',
                'Fecha Actualización'
            ];
            fputcsv($output, $encabezados);
            
            // Datos
            foreach ($facturas as $factura) {
                fputcsv($output, [
                    $factura['id'] ?? '',
                    $factura['numero_factura'] ?? '',
                    $factura['comercio_id'] ?? '',
                    $factura['nombre_comercio'] ?? '',
                    $factura['dias_mora_factura'] ?? '',
                    $factura['franja'] ?? '',
                    $factura['valor_factura'] ?? '',
                    $factura['estado'] ?? '',
                    $factura['fecha_creacion'] ?? '',
                    $factura['fecha_actualizacion'] ?? ''
                ]);
            }
            
            fclose($output);
            exit();
            
        } catch (Exception $e) {
            error_log("Error al generar reporte de facturas: " . $e->getMessage());
            echo "Error al generar reporte: " . $e->getMessage();
        }
    }
}
?>
