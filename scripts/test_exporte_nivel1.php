<?php
/**
 * Script de prueba para verificar que el exporte del coordinador
 * no muestre "Sin tipificar" en la columna Nivel 1 - Tipo
 */

$base_path = dirname(__DIR__);
require_once $base_path . '/config.php';

echo "==========================================\n";
echo "TEST: Verificación de exporte - Nivel 1\n";
echo "==========================================\n\n";

try {
    $conn = getDBConnection();
    
    // Función para mapear nivel 1 a texto (igual que en index.php)
    $mapearNivel1 = function($nivel1) {
        // Si está vacío o es NULL, mostrar "Sin tipificar"
        if (empty($nivel1) || trim($nivel1) === '') {
            return 'Sin tipificar';
        }
        
        // Limpiar espacios en blanco
        $nivel1 = trim($nivel1);
        
        $mapa = [
            'hacer_llamada' => 'HACER LLAMADA',
            'interaccion' => 'INTERACCION',
            'INTERACCION' => 'INTERACCION',
            'HACER LLAMADA' => 'HACER LLAMADA',
            '1' => 'CONTACTADO',
            '2' => 'NO CONTACTADO'
        ];
        
        // Verificar si existe en el mapa
        if (isset($mapa[$nivel1])) {
            return $mapa[$nivel1];
        }
        
        // Si no está en el mapa, verificar si ya es un texto legible
        if (in_array($nivel1, ['HACER LLAMADA', 'INTERACCION', 'CONTACTADO', 'NO CONTACTADO'])) {
            return $nivel1;
        }
        
        // Si no coincide, devolver el valor original
        return $nivel1 ?: 'Sin tipificar';
    };
    
    // 1. Consultar gestiones recientes
    echo "1. Consultando gestiones de los últimos 30 días...\n";
    
    $fecha_inicio = date('Y-m-d', strtotime('-30 days'));
    $fecha_fin = date('Y-m-d');
    
    $sql_gestiones = "SELECT 
                        g.id,
                        g.fecha_creacion,
                        u.nombre_completo as asesor_nombre,
                        COALESCE(c.nombre_comercio, 'N/A') as comercio_nombre,
                        g.nivel1_tipo,
                        g.nivel2_clasificacion,
                        g.nivel3_detalle
                    FROM gestiones g
                    LEFT JOIN usuarios u ON CAST(g.asesor_cedula AS CHAR) = CAST(u.cedula AS CHAR)
                    LEFT JOIN comercio c ON g.cliente_id = c.id
                    WHERE DATE(g.fecha_creacion) BETWEEN ? AND ?
                    ORDER BY g.fecha_creacion DESC
                    LIMIT 20";
    
    $stmt_gestiones = $conn->prepare($sql_gestiones);
    $stmt_gestiones->execute([$fecha_inicio, $fecha_fin]);
    $gestiones = $stmt_gestiones->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($gestiones)) {
        echo "   ⚠ No hay gestiones en el rango de fechas ($fecha_inicio a $fecha_fin)\n";
        echo "   Probando con todas las gestiones...\n\n";
        
        $sql_todas = "SELECT 
                        g.id,
                        g.fecha_creacion,
                        u.nombre_completo as asesor_nombre,
                        COALESCE(c.nombre_comercio, 'N/A') as comercio_nombre,
                        g.nivel1_tipo,
                        g.nivel2_clasificacion,
                        g.nivel3_detalle
                    FROM gestiones g
                    LEFT JOIN usuarios u ON CAST(g.asesor_cedula AS CHAR) = CAST(u.cedula AS CHAR)
                    LEFT JOIN comercio c ON g.cliente_id = c.id
                    ORDER BY g.fecha_creacion DESC
                    LIMIT 20";
        
        $stmt_todas = $conn->query($sql_todas);
        $gestiones = $stmt_todas->fetchAll(PDO::FETCH_ASSOC);
    }
    
    if (empty($gestiones)) {
        echo "   ✗ ERROR: No hay gestiones en la base de datos\n";
        exit(1);
    }
    
    echo "   ✓ Se encontraron " . count($gestiones) . " gestiones\n\n";
    
    // 2. Verificar el mapeo de cada gestión
    echo "2. Verificando mapeo de nivel1_tipo para cada gestión...\n\n";
    
    $sin_tipificar = 0;
    $con_tipificacion = 0;
    $errores = [];
    
    foreach ($gestiones as $gestion) {
        $id = $gestion['id'];
        $fecha = $gestion['fecha_creacion'];
        $nivel1_raw = $gestion['nivel1_tipo'];
        $nivel1_mapeado = $mapearNivel1($nivel1_raw);
        $asesor = $gestion['asesor_nombre'] ?? 'N/A';
        $comercio = $gestion['comercio_nombre'] ?? 'N/A';
        
        echo "   Gestión ID $id ($fecha):\n";
        echo "      - Asesor: $asesor\n";
        echo "      - Comercio: $comercio\n";
        echo "      - nivel1_tipo RAW: " . var_export($nivel1_raw, true) . "\n";
        echo "      - nivel1_tipo MAPEADO: '$nivel1_mapeado'\n";
        
        if ($nivel1_mapeado === 'Sin tipificar') {
            $sin_tipificar++;
            echo "      ✗ PROBLEMA: Muestra 'Sin tipificar'\n";
            $errores[] = [
                'id' => $id,
                'fecha' => $fecha,
                'nivel1_raw' => $nivel1_raw,
                'asesor' => $asesor,
                'comercio' => $comercio
            ];
        } else {
            $con_tipificacion++;
            echo "      ✓ OK: Muestra '$nivel1_mapeado'\n";
        }
        
        echo "\n";
    }
    
    // 3. Resumen
    echo "==========================================\n";
    echo "RESUMEN\n";
    echo "==========================================\n";
    echo "Total de gestiones analizadas: " . count($gestiones) . "\n";
    echo "Gestiones con tipificación correcta: $con_tipificacion\n";
    echo "Gestiones sin tipificar (problema): $sin_tipificar\n";
    echo "\n";
    
    if ($sin_tipificar > 0) {
        echo "⚠ ATENCIÓN: Se encontraron $sin_tipificar gestión(es) que muestran 'Sin tipificar'\n";
        echo "\nGestiones con problema:\n";
        foreach ($errores as $error) {
            echo "  - ID: {$error['id']}, Fecha: {$error['fecha']}, nivel1_tipo: " . var_export($error['nivel1_raw'], true) . "\n";
            echo "    Asesor: {$error['asesor']}, Comercio: {$error['comercio']}\n";
        }
        
        echo "\n";
        echo "Posibles causas:\n";
        echo "1. El campo nivel1_tipo está vacío o NULL en la base de datos\n";
        echo "2. El valor guardado no coincide con los valores del mapa ('hacer_llamada', 'interaccion', etc.)\n";
        echo "3. El valor tiene espacios en blanco o caracteres no esperados\n";
        
        exit(1);
    } else {
        echo "✓ ÉXITO: Todas las gestiones tienen nivel1_tipo mapeado correctamente\n";
        echo "   El exporte del coordinador NO mostrará 'Sin tipificar'\n";
    }
    
    echo "\n";
    
    // 4. Prueba adicional: verificar valores específicos
    echo "3. Verificando valores específicos del mapa...\n\n";
    
    $valores_esperados = [
        'hacer_llamada' => 'HACER LLAMADA',
        'interaccion' => 'INTERACCION',
        '1' => 'CONTACTADO',
        '2' => 'NO CONTACTADO'
    ];
    
    foreach ($valores_esperados as $valor_raw => $valor_esperado) {
        $mapeado = $mapearNivel1($valor_raw);
        if ($mapeado === $valor_esperado) {
            echo "   ✓ '$valor_raw' -> '$valor_esperado' (CORRECTO)\n";
        } else {
            echo "   ✗ '$valor_raw' -> '$mapeado' (ESPERABA: '$valor_esperado')\n";
        }
    }
    
    // Probar valores vacíos
    echo "\n   Probando valores vacíos/NULL:\n";
    $valores_vacios = ['', null, '   ', 'NULL'];
    foreach ($valores_vacios as $valor_vacio) {
        $mapeado = $mapearNivel1($valor_vacio);
        if ($mapeado === 'Sin tipificar') {
            echo "   ✓ " . var_export($valor_vacio, true) . " -> 'Sin tipificar' (CORRECTO)\n";
        } else {
            echo "   ✗ " . var_export($valor_vacio, true) . " -> '$mapeado' (ESPERABA: 'Sin tipificar')\n";
        }
    }
    
    echo "\n";
    echo "==========================================\n";
    echo "TEST COMPLETADO\n";
    echo "==========================================\n";
    
} catch (Exception $e) {
    echo "\n✗ ERROR: " . $e->getMessage() . "\n";
    echo "   Línea: " . $e->getLine() . "\n";
    echo "   Archivo: " . $e->getFile() . "\n";
    exit(1);
}

?>

