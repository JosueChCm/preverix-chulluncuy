<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

// Expediente vigente: la fila no histórica de mayor versión.
$expediente = db()->query(
    'SELECT id, cliente, pais, oferta, ruta, objetivo
       FROM expedientes
      WHERE es_historico = 0
      ORDER BY version DESC, id DESC
      LIMIT 1'
)->fetch();

$sedes = [];
if ($expediente) {
    $consulta = db()->prepare('SELECT nombre FROM sedes WHERE expediente_id = ? ORDER BY id');
    $consulta->execute([$expediente['id']]);
    $sedes = $consulta->fetchAll(PDO::FETCH_COLUMN);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>PREVERIX</title>
    <link rel="stylesheet" href="assets/estilo.css">
</head>
<body>
<header class="cabecera">
    <h1>PREVERIX</h1>
</header>

<main class="contenido">
    <?php if ($expediente): ?>
        <section class="tarjeta">
            <h2><?= e($expediente['cliente']) ?></h2>
            <dl class="ficha">
                <dt>País</dt>     <dd><?= e($expediente['pais']) ?></dd>
                <dt>Oferta</dt>   <dd><?= e($expediente['oferta']) ?></dd>
                <dt>Ruta</dt>     <dd><?= e($expediente['ruta']) ?></dd>
                <dt>Objetivo</dt> <dd><?= e($expediente['objetivo']) ?></dd>
                <dt>Sedes</dt>    <dd><?= e(implode(', ', $sedes)) ?: '—' ?></dd>
            </dl>
        </section>
    <?php else: ?>
        <p class="aviso">No hay un expediente registrado en la base.</p>
    <?php endif; ?>

    <nav class="menu" aria-label="Pantallas">
        <a href="expediente.php">Expediente</a>
        <a href="directorio.php">Directorio</a>
        <a href="afirmacion.php">Afirmación</a>
    </nav>
    <p class="nota">El detalle de un cargo o de una persona se abre desde el directorio.</p>
</main>
</body>
</html>
