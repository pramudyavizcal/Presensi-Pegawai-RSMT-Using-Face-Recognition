<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$name=getenv('PRESENSI_DATABASE');
if (!preg_match('/^presensi_face_test_[0-9]+$/D',$name)) throw new RuntimeException('Test database name required.');
$db=new mysqli('localhost','root','');
$db->query("SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");
if (($argv[1]??'')==='drop') {
    if ($db->query("SHOW DATABASES LIKE '$name'")->num_rows) {
        $db->query("DROP DATABASE `$name`");
    }
    exit;
}
if(($argv[1]??'')==='seed-unclosed'){
    $db->select_db($name);
    $db->query("INSERT INTO temporary_presensi(id,shift,jam_datang,jam_pulang,status,keterlambatan,durasi,photo) VALUES(1,'Pagi',DATE_SUB(CONCAT(CURDATE(),' 07:00:00'),INTERVAL 2 DAY),NULL,'Tepat Waktu','','','old-photo.jpg')");
    exit;
}
if(($argv[1]??'')==='check-repeat'){
    $db->select_db($name);
    $rows=$db->query("SELECT jam_datang FROM rekap_presensi WHERE id=1 AND jam_pulang IS NOT NULL AND keterangan='Presensi wajah'")->fetch_all(MYSQLI_ASSOC);
    if(count($rows)!==2 || $rows[0]['jam_datang']===$rows[1]['jam_datang'])throw new RuntimeException('Repeated attendance sessions not preserved');
    if($db->query('SELECT id FROM temporary_presensi WHERE id=1')->num_rows!==0)throw new RuntimeException('Session not closed');
    exit;
}
if(($argv[1]??'')==='check-unclosed'){
    $db->select_db($name);
    $rows=$db->query("SELECT jam_pulang,durasi,photo,keterangan FROM rekap_presensi WHERE id=1 AND keterangan LIKE 'Belum absen pulang%'")->fetch_all(MYSQLI_ASSOC);
    if(count($rows)!==1 || $rows[0]['jam_pulang']!==null || $rows[0]['durasi']!==null || $rows[0]['photo']!=='old-photo.jpg')throw new RuntimeException('Old attendance was not preserved');
    if($db->query('SELECT id FROM temporary_presensi WHERE id=1')->num_rows!==1)throw new RuntimeException('New attendance missing');
    exit;
}
$db->query("CREATE DATABASE `$name` CHARACTER SET utf8mb4"); $db->select_db($name);
foreach(['pegawai','barcode','departemen','jam_jaga','jam_masuk','jadwal_pegawai','jadwal_tambahan','temporary_presensi','rekap_presensi','set_keterlambatan','admin_absensi'] as $table) $db->query("CREATE TABLE `$table` LIKE sik.`$table`");
$sql=file_get_contents(__DIR__.'/../migrations/001_face_profiles.sql');$db->multi_query($sql);do{if($r=$db->store_result())$r->free();}while($db->more_results()&&$db->next_result());
$values=[];$columns=[];
foreach($db->query('SHOW COLUMNS FROM pegawai')->fetch_all(MYSQLI_ASSOC) as $col){
    $key=$col['Field'];$type=$col['Type'];$columns[]='`'.$key.'`';
    if(strpos($type,'enum(')===0){preg_match("/enum\('([^']+)'/",$type,$m);$value=$m[1];}
    elseif(preg_match('/int|double|float|decimal/',$type))$value=0;
    elseif(strpos($type,'date')===0)$value='2000-01-01';
    else $value='-';
    $overrides=['id'=>1,'nik'=>'FACE-TEST-1','nama'=>'Pegawai Uji Wajah','stts_aktif'=>'AKTIF','departemen'=>'TST'];
    if(isset($overrides[$key]))$value=$overrides[$key];
    $values[]="'".$db->real_escape_string((string)$value)."'";
}
$db->query('INSERT INTO pegawai('.implode(',',$columns).') VALUES('.implode(',',$values).')');
$db->query("INSERT INTO departemen(dep_id,nama) VALUES('TST','Departemen Uji')");
$db->query("INSERT INTO barcode(id,barcode) VALUES(1,'TEST-CARD-1')");
$db->query("INSERT INTO jam_masuk(shift,jam_masuk,jam_pulang) VALUES('Pagi','07:00:00','14:00:00')");
$db->query("INSERT INTO jam_masuk(shift,jam_masuk,jam_pulang) VALUES('Pagi2','07:00:00','15:00:00')");
$today=new DateTimeImmutable('now',new DateTimeZone('Asia/Jakarta'));
foreach(['jadwal_pegawai'=>'Pagi','jadwal_tambahan'=>'Pagi2'] as $table=>$shift){
    $columns=['id','tahun','bulan'];$values=['1',"'".$today->format('Y')."'","'".$today->format('m')."'"];
    for($day=1;$day<=31;$day++){$columns[]='h'.$day;$values[]=$day===(int)$today->format('j')?"'$shift'":"''";}
    $db->query("INSERT INTO `$table` (".implode(',',$columns).') VALUES ('.implode(',',$values).')');
}
$db->query("INSERT INTO set_keterlambatan(toleransi,terlambat1,terlambat2) VALUES(5,15,30)");
$db->query("INSERT INTO admin_absensi(usere,passworde) VALUES(AES_ENCRYPT('face-test-admin','nur'),AES_ENCRYPT('face-test-password','windi'))");
echo base64_encode(file_get_contents(__DIR__.'/../../header-kanan.jpg'));
