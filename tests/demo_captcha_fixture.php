<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../app/bootstrap.php';
$demo=json_decode(file_get_contents(__DIR__.'/../storage/demo.json'),true,512,JSON_THROW_ON_ERROR);
if($demo['db_name']!==$config['db_name'].'_demo')throw new RuntimeException('Solo sesión DEMO de esta instalación.');
$expected='PIPAS_TLALPAN_'.strtoupper(substr(hash('sha256',$demo['db_name'].'|'.$config['base_path']),0,12));
if(($argv[1]??'')!==$expected || !preg_match('/^[a-zA-Z0-9,-]{16,128}$/D',$argv[2]??'') || !preg_match('/^[a-f0-9]{32}$/D',$argv[3]??''))throw new RuntimeException('Sesión inválida.');
session_name($expected);session_id($argv[2]);session_start();
if(!isset($_SESSION['login_captchas'][$argv[3]]))throw new RuntimeException('Desafío inexistente.');
$_SESSION['login_captchas'][$argv[3]]=['hash'=>hash('sha256','ABC23'),'expires'=>time()+300];session_write_close();
