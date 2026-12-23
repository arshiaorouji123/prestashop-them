<?php // one round of what the installer does to a new server
$new = fn ($db = '') => new PDO("mysql:host=127.0.0.1;port=3306$db", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
try {
    $new()->exec('CREATE DATABASE IF NOT EXISTS stress');
    for ($i = 0; $i < 6; ++$i) {
        $p = $new(';dbname=stress');
        $p->exec('CREATE TABLE ps_test (test tinyint(1) unsigned NOT NULL) ENGINE=InnoDB');
        $p->exec('DROP TABLE ps_test');
        usleep(150000);
    }
    $p = $new(';dbname=stress');
    for ($i = 0; $i < 60; ++$i) $p->exec("CREATE TABLE t$i (id int primary key auto_increment, a varchar(100), key(a)) ENGINE=InnoDB");
    $p->exec('DROP DATABASE stress');
    echo 'fine';
} catch (Throwable $e) { echo 'broken at ', $i ?? '-', ': ', $e->getMessage(); }
