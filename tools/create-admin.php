<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
function ask(string $s): string { fwrite(STDOUT,$s); $v=fgets(STDIN); return trim($v===false?'':$v); }
function secret(string $s): string {
    fwrite(STDOUT,$s); $tty=function_exists('posix_isatty')&&posix_isatty(STDIN);
    if($tty) system('stty -echo'); $v=fgets(STDIN); if($tty){system('stty echo');fwrite(STDOUT,PHP_EOL);}
    return trim($v===false?'':$v);
}
$name=ask('Полное имя администратора: ');$user=ask('Логин администратора: ');$email=ask('Email (можно пусто): ');
$pass=secret('Пароль (минимум 12 символов): ');$confirm=secret('Повторите пароль: ');
if($name===''||$user===''||strlen($name)>150||strlen($user)>50||($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))){fwrite(STDERR,"Проверьте имя, логин и email.\n");exit(1);}
if(strlen($pass)<12||!hash_equals($pass,$confirm)){fwrite(STDERR,"Пароли не совпадают или пароль короче 12 символов.\n");exit(1);}
try{
 $pdo=require __DIR__.'/../config/database.php';if(!$pdo instanceof PDO)throw new RuntimeException('DB connection unavailable');
 $n=(int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin' AND status='active'")->fetchColumn();
 if($n>0){fwrite(STDERR,"Активный администратор уже существует. Ничего не создано.\n");exit(1);}
 $s=$pdo->prepare("INSERT INTO users(full_name,username,email,password_hash,role,status) VALUES(:n,:u,:e,:p,'admin','active')");
 $s->execute(['n'=>$name,'u'=>$user,'e'=>$email===''?null:$email,'p'=>password_hash($pass,PASSWORD_DEFAULT)]);
 fwrite(STDOUT,"Администратор создан. ID: ".$pdo->lastInsertId().PHP_EOL);
}catch(Throwable $e){fwrite(STDERR,"Ошибка: ".$e->getMessage().PHP_EOL);exit(1);}
