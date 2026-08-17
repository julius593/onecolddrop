<?php
// ========================================================
// DESCARGA DIRECTA DE RECIBO EN PDF VÍA QR (DESCARGAR_RECIBO.PHP)
// ========================================================
include_once '../conexion.php';

if (!headers_sent() && session_status() === PHP_SESSION_NONE) {
    @session_start();
}

$idPedido = isset($_GET['idPedido']) ? (int)$_GET['idPedido'] : 0;

if (empty($idPedido)) {
    header("Location: micarrito.php");
    exit();
}

// 1. Consultar información del pedido
$sqlPedido = "SELECT * FROM pedidos WHERE idPEDIDOS = '$idPedido'";
$resPedido = $conn->query($sqlPedido);
$pedido = ($resPedido && $resPedido->num_rows > 0) ? $resPedido->fetch_assoc() : null;

if (!$pedido) {
    echo "<h2 style='text-align:center; margin-top:50px; font-family:sans-serif;'>Pedido no encontrado</h2>";
    exit();
}

// 2. Consultar ítems del carrito
$sqlItems = "SELECT c.*, p.Nombre, p.Costo, p.Talla, p.Color 
             FROM Carrito c 
             JOIN productos p ON c.PRODUCTOS_Codigo = p.Codigo 
             WHERE c.PEDIDOS_idPEDIDOS = '$idPedido'";
$resItems = $conn->query($sqlItems);

// 3. Calcular total
$sqlTotal = "SELECT sum(costoTotal) as total FROM Carrito WHERE PEDIDOS_idPEDIDOS = '$idPedido'";
$resTotal = $conn->query($sqlTotal);
$totalRow = $resTotal ? $resTotal->fetch_assoc() : null;
$montoTotal = ($totalRow && $totalRow['total'] !== null) ? (float)$totalRow['total'] : 0;

$st = $pedido['Estado'];
$esAprobado = ($st === 'Entregado' || $st === 'Aprobado');

// URL del QR para mostrar dentro del mismo documento PDF
$protocolo = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? "https" : "http";
$host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
$urlActual = "$protocolo://$host" . $_SERVER['REQUEST_URI'];
$urlQrApi = "https://api.qrserver.com/v1/create-qr-code/?size=180x180&margin=4&data=" . urlencode($urlActual);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Descargando Recibo Pedido #<?php echo htmlspecialchars($idPedido); ?> - ColdDrop</title>
    
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    
    <!-- Librería html2pdf.js -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>

    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f4f4f6;
            margin: 0;
            padding: 0;
            color: #333;
        }
        .auto-download-banner {
            max-width: 800px;
            margin: 25px auto 10px auto;
            background: #111;
            color: #fff;
            padding: 20px;
            border-radius: 12px;
            text-align: center;
            box-shadow: 0 4px 15px rgba(0,0,0,0.15);
        }
        .invoice-box {
            max-width: 800px;
            margin: 20px auto 40px auto;
            padding: 40px;
            background: #fff;
            border-radius: 15px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
        }
        .header-receipt {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 2px solid #111;
            padding-bottom: 20px;
            margin-bottom: 30px;
        }
        .brand-title {
            font-size: 28px;
            font-weight: 700;
            color: #111;
            margin: 0;
        }
        .receipt-info p {
            margin: 5px 0;
            font-size: 14px;
            color: #555;
        }
        .status-badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            color: #fff;
            background-color: #28a745;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin: 25px 0;
        }
        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #eee;
            font-size: 14px;
        }
        th {
            background-color: #111;
            color: #fff;
        }
        .summary-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 2px dashed #eee;
        }
        .btn-manual-download {
            display: inline-block;
            padding: 12px 24px;
            background: #dc3545;
            color: #fff;
            text-decoration: none;
            border-radius: 8px;
            font-weight: 600;
            border: none;
            cursor: pointer;
            margin-top: 10px;
        }
    </style>
</head>
<body>

    <!-- Banner Informativo al Escanear QR -->
    <div class="auto-download-banner">
        <i class="fa-solid fa-circle-notch fa-spin" id="spinnerIcon" style="font-size: 28px; margin-bottom: 8px; color: #ffc107;"></i>
        <h2 style="margin: 5px 0 0 0; font-size: 20px;" id="bannerTitle">¡Escaneo de QR Exitoso!</h2>
        <p style="margin: 5px 0 10px 0; font-size: 14px; color: #ccc;" id="bannerDesc">Descargando automáticamente tu comprobante en PDF de Pedido #<?php echo htmlspecialchars($idPedido); ?>...</p>
        
        <button onclick="descargarPDF();" class="btn-manual-download">
            <i class="fa-solid fa-file-pdf"></i> ¿No se descargó automáticamente? Haz clic aquí
        </button>
    </div>

    <!-- Factura / Recibo HTML que se convierte a PDF -->
    <div class="invoice-box" id="documentToPdf">
        <div class="header-receipt">
            <div>
                <h1 class="brand-title">COLDDROP</h1>
                <p>Comprobante Oficial de Pedido (Verificado por Código QR)</p>
            </div>
            <div style="text-align: right;">
                <h3 style="margin:0;">Pedido #<?php echo htmlspecialchars($idPedido); ?></h3>
                <p>Fecha: <?php echo htmlspecialchars($pedido['Fecha']); ?></p>
            </div>
        </div>

        <div class="receipt-info" style="display: flex; justify-content: space-between;">
            <div>
                <p><strong>Cliente:</strong> <?php echo htmlspecialchars($pedido['Nombre']); ?></p>
                <p><strong>Vendedor:</strong> <?php echo htmlspecialchars($pedido['NombreVendedor']); ?></p>
            </div>
            <div style="text-align: right;">
                <p><strong>Estado del Pedido:</strong> 
                    <span class="status-badge"><?php echo htmlspecialchars($st); ?></span>
                </p>
            </div>
        </div>

        <!-- Tabla de Productos -->
        <table>
            <thead>
                <tr>
                    <th>Código</th>
                    <th>Producto</th>
                    <th>Talla / Color</th>
                    <th>Precio Unit.</th>
                    <th>Cantidad</th>
                    <th>Subtotal</th>
                </tr>
            </thead>
            <tbody>
                <?php
                if ($resItems && $resItems->num_rows > 0) {
                    while($row = $resItems->fetch_assoc()) {
                        echo "<tr>";
                            echo "<td>".htmlspecialchars($row['PRODUCTOS_Codigo'])."</td>";
                            echo "<td>".htmlspecialchars($row['Nombre'])."</td>";
                            echo "<td>".htmlspecialchars($row['Talla'])." / ".htmlspecialchars($row['Color'])."</td>";
                            echo "<td>$".number_format($row['Costo'], 2)."</td>";
                            echo "<td>".htmlspecialchars($row['cantidad'])."</td>";
                            echo "<td>$".number_format($row['costoTotal'], 2)."</td>";
                        echo "</tr>";
                    }
                } else {
                    echo "<tr><td colspan='6' style='text-align:center;'>No hay productos registrados en este pedido.</td></tr>";
                }
                ?>
            </tbody>
        </table>

        <!-- Resumen de Pago y Sello QR -->
        <div class="summary-container">
            <div style="display: flex; align-items: center; gap: 15px; background: #f8f9fa; padding: 12px 16px; border-radius: 12px; border: 1px dashed #bbb;">
                <img src="<?php echo $urlQrApi; ?>" alt="Código QR del Recibo #<?php echo $idPedido; ?>" style="width: 100px; height: 100px; border-radius: 8px; border: 1px solid #ddd; background: #fff; padding: 4px;">
                <div>
                    <strong style="font-size: 14px; color: #111; display: block;"><i class="fa-solid fa-shield-check" style="color: #28a745;"></i> Documento Auténtico</strong>
                    <span style="font-size: 11px; color: #555;">Descargado directamente mediante escaneo del Código QR oficial de ColdDrop.</span>
                </div>
            </div>

            <div style="text-align: right;">
                <h2 style="margin: 0; font-size: 24px; color: #111;">Total General: $<?php echo number_format($montoTotal, 2); ?></h2>
                <p style="color: #666; font-size: 13px; margin-top: 5px;">¡Gracias por tu preferencia en ColdDrop!</p>
            </div>
        </div>
    </div>

    <!-- Script de Descarga Automática del PDF al Cargar -->
    <script>
    function descargarPDF() {
        const element = document.getElementById('documentToPdf');
        const opt = {
            margin:       0.5,
            filename:     'Pedido_ColdDrop_#<?php echo $idPedido; ?>.pdf',
            image:        { type: 'jpeg', quality: 0.98 },
            html2canvas:  { scale: 2, useCORS: true },
            jsPDF:        { unit: 'in', format: 'letter', orientation: 'portrait' }
        };
        
        return html2pdf().set(opt).from(element).save().then(() => {
            const icon = document.getElementById('spinnerIcon');
            if (icon) {
                icon.className = 'fa-solid fa-circle-check';
                icon.style.color = '#28a745';
            }
            const title = document.getElementById('bannerTitle');
            if (title) title.innerText = '¡PDF Descargado Exitosamente!';
            const desc = document.getElementById('bannerDesc');
            if (desc) desc.innerText = 'El archivo PDF se ha guardado en las descargas de tu celular/dispositivo.';
        });
    }

    // Al abrir el código QR en el dispositivo móvil, la descarga del PDF inicia automáticamente
    window.addEventListener('DOMContentLoaded', function() {
        setTimeout(function() {
            descargarPDF();
        }, 500);
    });
    </script>
</body>
</html>
