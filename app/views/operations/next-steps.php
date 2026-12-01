<?php
$required=['organizacion'=>'Organizaciones','zona'=>'Zonas','garza'=>'Puntos de carga','territorio'=>'Cobertura','vehiculo'=>'Vehículos','tarifa'=>'Tarifas','contrato'=>'Contratos','periodo'=>'Periodos'];
$missing=[];foreach($required as $entity=>$caption){if(!(int)$op->db->query("SELECT COUNT(*) FROM op_$entity WHERE activo=1")->fetchColumn())$missing[$entity]=$caption;}
?>
<?php if($missing):?><details class="op-setup-strip"><summary><span class="op-icon"><?= icon('settings') ?></span><span><strong>Completa tus catálogos</strong><small><?= count($missing) ?> pendientes para operar</small></span><span class="op-strip-action">Ver pendientes</span></summary><div class="op-setup-links"><?php foreach($missing as $entity=>$caption):?><?php if($admin):?><a href="<?= e(url('op-catalogos',['tipo'=>$entity])) ?>"><?= e($caption) ?> <?= icon('arrow') ?></a><?php else:?><span><?= e($caption) ?> · ROOT</span><?php endif;?><?php endforeach;?></div></details><?php endif;?>
