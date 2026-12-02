<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

try {
    $pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=reportesnextlevel_v2', 'root', '12021706', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

    echo "<h1>🔍 BUSCANDO NIVEL INICIAL</h1><hr>";

    // Buscar niveles que contengan "inicial"
    $stmt = $pdo->query("SELECT * FROM niveles WHERE nombre LIKE '%inicial%' OR codigo LIKE '%INI%'");
    $niveles = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($niveles)) {
        echo "<p>❌ No se encontró ningún nivel con 'Inicial' en el nombre</p>";
        echo "<p>Todos los niveles:</p>";
        $stmt2 = $pdo->query("SELECT * FROM niveles");
        foreach ($stmt2->fetchAll(PDO::FETCH_ASSOC) as $n) {
            echo "<li>ID: {$n['id_nivel']} - Nombre: {$n['nombre']} - Código: {$n['codigo']}</li>";
        }
        exit;
    }

    foreach ($niveles as $nivel) {
        $idNivel = $nivel['id_nivel'];
        echo "<h3>Nivel encontrado: ID=$idNivel - {$nivel['nombre']} (código: {$nivel['codigo']})</h3>";
        
        // Grados de este nivel
        $stmt = $pdo->prepare("SELECT * FROM grados WHERE id_nivel = ?");
        $stmt->execute([$idNivel]);
        $grados = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo "<p>Grados de este nivel: " . count($grados) . "</p>";
        foreach ($grados as $g) {
            echo "<li>Grado ID={$g['id_grado']} - {$g['nombre']} (orden: {$g['orden']})</li>";
            
            // Alumnos de este grado
            $stmt2 = $pdo->prepare("SELECT * FROM alumnos WHERE id_grado = ?");
            $stmt2->execute([$g['id_grado']]);
            $alumnos = $stmt2->fetchAll(PDO::FETCH_ASSOC);
            echo "<ul>Alumnos en este grado: " . count($alumnos) . "</ul>";
            foreach ($alumnos as $a) {
                echo "  <li>Alumno ID={$a['id_alumno']} - {$a['nombres']} {$a['apellidos']} (código: {$a['codigo']})</li>";
                
                // Matrículas de este alumno
                $stmt3 = $pdo->prepare("SELECT * FROM matriculas WHERE id_alumno = ?");
                $stmt3->execute([$a['id_alumno']]);
                $matriculas = $stmt3->fetchAll(PDO::FETCH_ASSOC);
                echo "    <ul>Matrículas: " . count($matriculas) . "</ul>";
                foreach ($matriculas as $m) {
                    echo "      <li>Matrícula ID={$m['id_matricula']} - código: {$m['codigo']} - estado: {$m['estado']}</li>";
                    
                    // Cuentas por cobrar de esta matrícula
                    $stmt4 = $pdo->prepare("SELECT * FROM cuentas_por_cobrar WHERE id_matricula = ?");
                    $stmt4->execute([$m['id_matricula']]);
                    $cuentas = $stmt4->fetchAll(PDO::FETCH_ASSOC);
                    echo "        <ul>Cuentas por cobrar: " . count($cuentas) . "</ul>";
                    foreach ($cuentas as $c) {
                        echo "          <li>Cuenta ID={$c['id_cuenta']} - referencia: {$c['referencia']}</li>";
                        
                        // PagoDetalle de estas cuentas
                        $stmt5 = $pdo->prepare("SELECT * FROM pago_detalles WHERE id_cuenta = ?");
                        $stmt5->execute([$c['id_cuenta']]);
                        $detalles = $stmt5->fetchAll(PDO::FETCH_ASSOC);
                        echo "            <ul>PagoDetalles: " . count($detalles) . "</ul>";
                    }
                    
                    // Pagos de esta matrícula
                    $stmt6 = $pdo->prepare("SELECT * FROM pagos WHERE id_matricula = ?");
                    $stmt6->execute([$m['id_matricula']]);
                    $pagos = $stmt6->fetchAll(PDO::FETCH_ASSOC);
                    echo "        <ul>Pagos: " . count($pagos) . "</ul>";
                    foreach ($pagos as $p) {
                        echo "          <li>Pago ID={$p['id_pago']} - código: {$p['codigo']}</li>";
                        
                        // MovimientoCaja de estos pagos
                        $stmt7 = $pdo->prepare("SELECT * FROM movimiento_caja WHERE id_pago = ?");
                        $stmt7->execute([$p['id_pago']]);
                        $movs = $stmt7->fetchAll(PDO::FETCH_ASSOC);
                        echo "            <ul>MovimientoCaja: " . count($movs) . "</ul>";
                    }
                    
                    // ComprobantePago de estos pagos
                    $stmt8 = $pdo->prepare("SELECT * FROM comprobante_pago WHERE id_pago = ?");
                    foreach ($pagos as $p2) {
                        $stmt8->execute([$p2['id_pago']]);
                        $comps = $stmt8->fetchAll(PDO::FETCH_ASSOC);
                        echo "        <ul>Comprobantes: " . count($comps) . "</ul>";
                    }
                }
            }
        }
        
        // Matrículas que usen directamente este nivel (independientemente del alumno)
        $stmt = $pdo->prepare("SELECT * FROM matriculas WHERE id_nivel = ?");
        $stmt->execute([$idNivel]);
        $matriculasNivel = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo "<p>Matrículas directamente con este nivel: " . count($matriculasNivel) . "</p>";
    }

} catch (Exception $e) {
    echo "<h2>❌ ERROR</h2><p>" . $e->getMessage() . "</p>";
}
?>