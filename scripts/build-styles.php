<?php
declare(strict_types=1);
// Una sola URL CSS: compatible con el alias existente del servidor dedicado.
$target=__DIR__.'/../public/css/app.css';$marker='/* BEGIN OPERATIONS BUNDLE */';
$base=explode($marker,file_get_contents($target),2)[0];
file_put_contents($target,rtrim($base)."\n\n".$marker."\n".file_get_contents(__DIR__.'/../public/css/operations.css'));
echo "Estilos de operación integrados en app.css.\n";
