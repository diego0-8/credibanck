<?php
/**
 * Script de prueba para verificar que nivel1_tipo se está guardando correctamente
 * en la tabla gestiones de la base de datos
 */

$base_path = dirname(__DIR__);
require_once $base_path . '/config.php';

echo "==========================================\n";
echo "TEST: Verificación de nivel1_tipo en gestiones\n";
echo "==========================================\n\n";

try {
    $conn = getDBConnection();
    
    // 1. Verificar estructura de la tabla
    echo "1. Verificando estructura de la tabla gestiones...\n";
    $sql_estructura = "DESCRIBE gestiones";
    $stmt_estructura = $conn->query($sql_estructura);
    $columnas = $stmt_estructura->fetchAll(PDO::FETCH_ASSOC);
    
    $tiene_nivel1 = false;
    foreach ($columnas as $columna) {
        if ($columna['Field'] === 'nivel1_tipo') {
            $tiene_nivel1 = true;
            echo "   ✓ Columna nivel1_tipo encontrada\n";
            echo "   - Tipo: " . $columna['Type'] . "\n";
            echo "   - Null: " . $columna['Null'] . "\n";
            echo "   - Default: " . ($columna['Default'] ?? 'NULL') . "\n";
            break;
        }
    }
    
    if (!$tiene_nivel1) {
        echo "   ✗ ERROR: La columna nivel1_tipo NO existe en la tabla gestiones\n";
        exit(1);
    }
    
    echo "\n";
    
    // 2. Revisar las últimas 10 gestiones y su nivel1_tipo
    echo "2. Revisando las últimas 10 gestiones guardadas...\n";
    $sql_ultimas = "SELECT id, fecha_creacion, nivel1_tipo, nivel2_clasificacion, nivel3_detalle 
                    FROM gestiones 
                    ORDER BY id DESC 
                    LIMIT 10";
    $stmt_ultimas = $conn->query($sql_ultimas);
    $gestiones = $stmt_ultimas->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($gestiones)) {
        echo "   ⚠ No hay gestiones en la base de datos\n";
    } else {
        $con_nivel1 = 0;
        $sin_nivel1 = 0;
        
        foreach ($gestiones as $gestion) {
            $id = $gestion['id'];
            $fecha = $gestion['fecha_creacion'];
            $nivel1 = $gestion['nivel1_tipo'];
            $nivel2 = $gestion['nivel2_clasificacion'] ?? 'NULL';
            $nivel3 = $gestion['nivel3_detalle'] ?? 'NULL';
            
            if (empty($nivel1) || trim($nivel1) === '') {
                $sin_nivel1++;
                echo "   ✗ ID $id ($fecha): nivel1_tipo = VACÍO/NULL\n";
                echo "      - nivel2: $nivel2, nivel3: $nivel3\n";
            } else {
                $con_nivel1++;
                echo "   ✓ ID $id ($fecha): nivel1_tipo = '$nivel1'\n";
                echo "      - nivel2: $nivel2, nivel3: $nivel3\n";
            }
        }
        
        echo "\n   Resumen:\n";
        echo "   - Gestiones CON nivel1_tipo: $con_nivel1\n";
        echo "   - Gestiones SIN nivel1_tipo: $sin_nivel1\n";
    }
    
    echo "\n";
    
    // 3. Intentar insertar una gestión de prueba con nivel1_tipo
    echo "3. Insertando gestión de prueba con nivel1_tipo...\n";
    
    // Obtener un asesor válido para la prueba
    $sql_asesor = "SELECT cedula FROM usuarios WHERE rol = 'asesor' LIMIT 1";
    $stmt_asesor = $conn->query($sql_asesor);
    $asesor = $stmt_asesor->fetch(PDO::FETCH_ASSOC);
    
    if (!$asesor) {
        echo "   ✗ ERROR: No hay asesores en la base de datos para la prueba\n";
        exit(1);
    }
    
    $asesor_cedula = $asesor['cedula'];
    
    // Obtener un comercio válido
    $sql_comercio = "SELECT id FROM comercio LIMIT 1";
    $stmt_comercio = $conn->query($sql_comercio);
    $comercio = $stmt_comercio->fetch(PDO::FETCH_ASSOC);
    
    if (!$comercio) {
        echo "   ✗ ERROR: No hay comercios en la base de datos para la prueba\n";
        exit(1);
    }
    
    $comercio_id = $comercio['id'];
    
    // Insertar gestión de prueba
    $sql_insert = "INSERT INTO gestiones (
        asesor_cedula,
        cliente_id,
        canal_contacto,
        contrato_id,
        nivel1_tipo,
        nivel2_clasificacion,
        nivel3_detalle,
        observaciones,
        llamada_telefonica,
        whatsapp,
        correo_electronico,
        sms,
        correo_fisico,
        mensajeria_aplicacion,
        duracion_segundos,
        fecha_pago,
        valor_pago
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    
    $nivel1_test = 'hacer_llamada';
    $nivel2_test = '1.1';
    $nivel3_test = '1';
    
    $stmt_insert = $conn->prepare($sql_insert);
    $resultado = $stmt_insert->execute([
        $asesor_cedula,
        $comercio_id,
        'llamada',
        'TEST-001',
        $nivel1_test,  // nivel1_tipo
        $nivel2_test,
        $nivel3_test,
        'Gestión de prueba para verificar nivel1_tipo',
        'si',
        'no',
        'no',
        'no',
        'no',
        'no',
        60,
        null,
        null
    ]);
    
    if ($resultado) {
        $id_insertado = $conn->lastInsertId();
        echo "   ✓ Gestión de prueba insertada con ID: $id_insertado\n";
        echo "      - nivel1_tipo guardado: '$nivel1_test'\n";
        
        // Verificar que se guardó correctamente
        $sql_verificar = "SELECT nivel1_tipo FROM gestiones WHERE id = ?";
        $stmt_verificar = $conn->prepare($sql_verificar);
        $stmt_verificar->execute([$id_insertado]);
        $verificacion = $stmt_verificar->fetch(PDO::FETCH_ASSOC);
        
        if ($verificacion && $verificacion['nivel1_tipo'] === $nivel1_test) {
            echo "   ✓ VERIFICACIÓN EXITOSA: nivel1_tipo se guardó correctamente\n";
            
            // Limpiar - eliminar la gestión de prueba
            $sql_limpiar = "DELETE FROM gestiones WHERE id = ?";
            $stmt_limpiar = $conn->prepare($sql_limpiar);
            $stmt_limpiar->execute([$id_insertado]);
            echo "   ✓ Gestión de prueba eliminada\n";
        } else {
            echo "   ✗ ERROR: nivel1_tipo NO se guardó correctamente\n";
            echo "      - Valor esperado: '$nivel1_test'\n";
            echo "      - Valor guardado: '" . ($verificacion['nivel1_tipo'] ?? 'NULL') . "'\n";
        }
    } else {
        echo "   ✗ ERROR: No se pudo insertar la gestión de prueba\n";
    }
    
    echo "\n";
    
    // 4. Probar con el otro valor (interaccion)
    echo "4. Probando con nivel1_tipo = 'interaccion'...\n";
    
    $nivel1_test2 = 'interaccion';
    
    $stmt_insert2 = $conn->prepare($sql_insert);
    $resultado2 = $stmt_insert2->execute([
        $asesor_cedula,
        $comercio_id,
        'whatsapp',
        'TEST-002',
        $nivel1_test2,  // nivel1_tipo
        '2.0',
        '1',
        'Gestión de prueba 2 para verificar nivel1_tipo',
        'no',
        'si',
        'no',
        'no',
        'no',
        'no',
        120,
        null,
        null
    ]);
    
    if ($resultado2) {
        $id_insertado2 = $conn->lastInsertId();
        echo "   ✓ Gestión de prueba 2 insertada con ID: $id_insertado2\n";
        
        $stmt_verificar2 = $conn->prepare($sql_verificar);
        $stmt_verificar2->execute([$id_insertado2]);
        $verificacion2 = $stmt_verificar2->fetch(PDO::FETCH_ASSOC);
        
        if ($verificacion2 && $verificacion2['nivel1_tipo'] === $nivel1_test2) {
            echo "   ✓ VERIFICACIÓN EXITOSA: nivel1_tipo = 'interaccion' se guardó correctamente\n";
            
            $stmt_limpiar2 = $conn->prepare($sql_limpiar);
            $stmt_limpiar2->execute([$id_insertado2]);
            echo "   ✓ Gestión de prueba 2 eliminada\n";
        } else {
            echo "   ✗ ERROR: nivel1_tipo = 'interaccion' NO se guardó correctamente\n";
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

