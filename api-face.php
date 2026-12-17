<?php
declare(strict_types=1);
ini_set('display_errors','0');
session_start();
date_default_timezone_set('Asia/Jakarta');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
require_once __DIR__.'/../conf/conf.php';
require_once __DIR__.'/face-core.php';
require_once __DIR__.'/face-liveness.php';
function respond($data, $code=200) { http_response_code($code); echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE); exit; }
function admin_required() { if (empty($_SESSION['face_admin_until']) || $_SESSION['face_admin_until']<time()) respond(['error'=>'Silakan masuk sebagai admin terlebih dahulu.'],401); }
function profiles($db) { return face_rows($db,"SELECT f.employee_id,f.descriptors FROM presensi_face_profiles f JOIN pegawai p ON p.id=f.employee_id WHERE p.stts_aktif='AKTIF'"); }
function employee($db,$id) {
    $rows=face_rows($db,"SELECT p.id,p.nama,p.nik,p.departemen,b.barcode AS kartu,d.nama AS nama_departemen FROM pegawai p LEFT JOIN barcode b ON b.id=p.id LEFT JOIN departemen d ON d.dep_id=p.departemen WHERE p.id=? AND p.stts_aktif='AKTIF'",[$id]);
    if (!$rows) throw new InvalidArgumentException('Pegawai tidak ditemukan atau tidak aktif.');
    return $rows[0];
}
$db=null; $photoPath=null;
$photoDirectory=getenv('PRESENSI_PHOTO_DIR') ?: __DIR__.'/private/photos';
try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db=new mysqli($db_hostname,$db_username,$db_password,getenv('PRESENSI_DATABASE') ?: $db_name);
    $db->set_charset('utf8mb4');
    $db->query("SET time_zone = '+07:00'");
    if (empty($_SESSION['face_csrf'])) $_SESSION['face_csrf']=bin2hex(random_bytes(32));
    $action=$_GET['action']??'bootstrap';
    if (!is_string($action)) throw new InvalidArgumentException('Permintaan tidak valid.');
    $post=$_SERVER['REQUEST_METHOD']==='POST';
    if ($post) {
        if ((int)($_SERVER['CONTENT_LENGTH']??0)>1500000) respond(['error'=>'Data foto terlalu besar.'],413);
        $body=json_decode(file_get_contents('php://input'),true);
        if (!is_array($body)) throw new InvalidArgumentException('Format permintaan tidak valid.');
        if (!hash_equals($_SESSION['face_csrf'],(string)($_SERVER['HTTP_X_CSRF_TOKEN']??''))) respond(['error'=>'Sesi berubah. Muat ulang halaman.'],403);
    } else $body=[];
    $writes=['login','logout','enroll','remove','recognize','attend','live-start','live-step'];
    if (in_array($action,$writes,true) && !$post) respond(['error'=>'Metode tidak diizinkan.'],405);
    if ($action==='bootstrap') {
        $count=face_rows($db,'SELECT COUNT(*) AS total FROM presensi_face_profiles')[0]['total'];
        respond(['csrf'=>$_SESSION['face_csrf'],'admin'=>($_SESSION['face_admin_until']??0)>time(),'profiles'=>(int)$count]);
    }
    if ($action==='login') {
        if (($_SESSION['face_login_locked']??0)>time()) respond(['error'=>'Terlalu banyak percobaan. Tunggu 5 menit sebelum mencoba lagi.'],429);
        $username=$body['username']??''; $password=$body['password']??'';
        if (!is_string($username)||!is_string($password)||strlen($username)>100||strlen($password)>100) throw new InvalidArgumentException('Username atau password tidak valid.');
        $rows=face_rows($db,"SELECT 1 FROM admin_absensi WHERE usere=AES_ENCRYPT(?,'nur') AND passworde=AES_ENCRYPT(?,'windi') LIMIT 1",[$username,$password]);
        if (!$rows) {
            $_SESSION['face_login_attempts']=($_SESSION['face_login_attempts']??0)+1;
            if ($_SESSION['face_login_attempts']>=5) { $_SESSION['face_login_locked']=time()+300; $_SESSION['face_login_attempts']=0; }
            respond(['error'=>'Username atau password admin tidak cocok.'],401);
        }
        session_regenerate_id(true); $_SESSION['face_admin_until']=time()+1800; $_SESSION['face_login_attempts']=0;
        respond(['ok'=>true]);
    }
    if ($action==='logout') { unset($_SESSION['face_admin_until'],$_SESSION['face_match'],$_SESSION['face_live'],$_SESSION['face_live_pass']); respond(['ok'=>true]); }
    if ($action==='employees') {
        admin_required();
        respond(['employees'=>face_rows($db,"SELECT p.id,p.nik,p.nama,p.stts_aktif,p.departemen,d.nama AS nama_departemen,b.barcode AS kartu,f.updated_at FROM pegawai p LEFT JOIN barcode b ON b.id=p.id LEFT JOIN departemen d ON d.dep_id=p.departemen LEFT JOIN presensi_face_profiles f ON f.employee_id=p.id ORDER BY p.nama")]);
    }
    if ($action==='enroll') {
        admin_required();
        if (($body['consent']??false)!==true) throw new InvalidArgumentException('Konfirmasi persetujuan pegawai sebelum menyimpan wajah.');
        $id=(int)($body['employee_id']??0); $person=employee($db,$id);
        $card=trim((string)($body['card']??''));
        if (!preg_match('/^[a-zA-Z0-9._\/-]{1,25}$/D',$card)) throw new InvalidArgumentException('Nomor kartu wajib 1–25 karakter: huruf, angka, titik, garis miring, tanda hubung atau garis bawah.');
        if (!is_array($body['samples']??null)||count($body['samples'])!==3) throw new InvalidArgumentException('Ambil tiga sampel wajah terlebih dahulu.');
        $samples=array_map('face_vector',$body['samples']);
        foreach ($samples as $a) foreach ($samples as $b) if(face_distance($a,$b)>0.45) throw new InvalidArgumentException('Sampel wajah tidak konsisten. Ulangi pemindaian dengan orang yang sama.');
        $db->begin_transaction();
        // Serialize enrollment so duplicate templates cannot be registered concurrently.
        $lock=face_rows($db,"SELECT GET_LOCK('presensi_face_enroll',5) AS acquired");
        if ((int)$lock[0]['acquired']!==1) throw new InvalidArgumentException('Pendaftaran lain sedang diproses. Coba lagi.');
        face_rows($db,'SELECT id FROM pegawai WHERE id=? FOR UPDATE',[$id]);
        if (face_rows($db,'SELECT employee_id FROM presensi_face_profiles WHERE employee_id=? FOR UPDATE',[$id])) {
            throw new InvalidArgumentException('Wajah pegawai sudah terdaftar. Hapus data wajah sebelumnya sebelum mendaftarkan wajah baru.');
        }
        foreach (profiles($db) as $p) if ((int)$p['employee_id']!==$id) {
            foreach (json_decode($p['descriptors'],true) as $saved) foreach ($samples as $sample) if(face_distance($saved,$sample)<0.48) throw new InvalidArgumentException('Wajah ini sudah terdaftar untuk pegawai lain. Periksa identitas pegawai.');
        }
        $duplicate=face_rows($db,'SELECT id FROM barcode WHERE barcode=? AND id<>?',[$card,$id]);
        if ($duplicate) throw new InvalidArgumentException('Nomor kartu sudah digunakan pegawai lain.');
        $existingCard=face_rows($db,'SELECT id FROM barcode WHERE id=? FOR UPDATE',[$id]);
        if ($existingCard) face_query($db,'UPDATE barcode SET barcode=? WHERE id=?',[$card,$id]);
        else face_query($db,'INSERT INTO barcode (id,barcode) VALUES (?,?)',[$id,$card]);
        face_query($db,'INSERT INTO presensi_face_profiles (employee_id,descriptors,consent_at,updated_at) VALUES (?,?,NOW(),NOW())',[$id,json_encode($samples)]);
        face_query($db,"INSERT INTO presensi_face_audit(employee_id,event,created_at) VALUES (?,'enroll',NOW())",[$id]);
        $db->commit();
        respond(['ok'=>true,'message'=>'Wajah '.$person['nama'].' berhasil didaftarkan.']);
    }
    if ($action==='remove') {
        admin_required(); $id=(int)($body['employee_id']??0);
        $db->begin_transaction();
        face_query($db,'DELETE FROM presensi_face_profiles WHERE employee_id=?',[$id]);
        face_query($db,"INSERT INTO presensi_face_audit(employee_id,event,created_at) VALUES (?,'remove',NOW())",[$id]);
        $db->commit(); unset($_SESSION['face_match']); respond(['ok'=>true]);
    }
    if ($action==='live-start') {
        unset($_SESSION['face_match'],$_SESSION['face_live_pass']);
        $_SESSION['face_live']=live_new(microtime(true),face_vector($body['descriptor']??null));
        respond(['challenge'=>$_SESSION['face_live']['id'],'instruction'=>live_hint($_SESSION['face_live'])]);
    }
    if ($action==='live-step') {
        $state=$_SESSION['face_live']??null; unset($_SESSION['face_live']);
        if(!$state || !is_string($body['challenge']??null) || !hash_equals($state['id'],$body['challenge']))throw new InvalidArgumentException('Pemeriksaan gerakan tidak valid. Pindai ulang.');
        $descriptor=face_vector($body['descriptor']??null);
        $done=live_step($state,$body['points']??null,$descriptor,microtime(true));
        if($done) {
            $ticket=bin2hex(random_bytes(24));
            $_SESSION['face_live_pass']=['ticket'=>$ticket,'descriptor'=>$descriptor,'time'=>time()];
            respond(['done'=>true,'ticket'=>$ticket,'instruction'=>'Gerakan selesai. Sedang mengenali wajah.']);
        }
        $_SESSION['face_live']=$state;
        respond(['done'=>false,'instruction'=>live_hint($state),'step'=>$state['step']+1,'total'=>count($state['steps'])]);
    }
    if ($action==='recognize') {
        unset($_SESSION['face_match']);
        $live=$_SESSION['face_live_pass']??null;unset($_SESSION['face_live_pass']);
        $descriptor=face_vector($body['descriptor']??null);
        if(!$live || time()-$live['time']>10 || !is_string($body['liveness_ticket']??null) || !hash_equals($live['ticket'],$body['liveness_ticket']) || face_distance($live['descriptor'],$descriptor)>0.35)throw new InvalidArgumentException('Pemeriksaan gerakan wajah wajib diselesaikan sebelum presensi.');
        $match=face_best(profiles($db),$descriptor);
        if (!$match) respond(['matched'=>false,'message'=>'Wajah belum dikenali dengan yakin. Hadap kamera atau hubungi admin untuk pendaftaran.']);
        $person=employee($db,$match['employee_id']);
        if (empty($person['kartu'])) throw new InvalidArgumentException('Nomor kartu pegawai belum terdaftar. Hubungi admin.');
        $nonce=bin2hex(random_bytes(24));
        $_SESSION['face_match']=['id'=>(int)$person['id'],'nonce'=>$nonce,'time'=>time(),'motion_checked'=>true];
        $active=face_rows($db,'SELECT shift,jam_datang FROM temporary_presensi WHERE id=?',[$person['id']]);
        $shifts=face_rows($db,'SELECT shift,jam_masuk,jam_pulang FROM jam_masuk ORDER BY jam_masuk,shift');
        if($active)$active[0]['can_restart']=face_can_restart($active[0],$shifts,new DateTimeImmutable('now',new DateTimeZone('Asia/Jakarta')));
        $schedule=face_employee_schedule($db,$person['id'],$shifts,new DateTimeImmutable('now',new DateTimeZone('Asia/Jakarta')));
        respond(['matched'=>true,'person'=>$person,'active'=>$active[0]??null,'shifts'=>$shifts,'schedule'=>$schedule,'token'=>$nonce,'expires_in'=>120]);
    }
    if ($action==='attend') {
        $proof=$_SESSION['face_match']??null; unset($_SESSION['face_match']);
        if (!$proof||empty($proof['motion_checked'])||time()-$proof['time']>120||!hash_equals($proof['nonce'],(string)($body['token']??''))) throw new InvalidArgumentException('Pemindaian kedaluwarsa atau belum melalui pemeriksaan gerakan. Pindai wajah kembali.');
        $mode=$body['mode']??'';
        if (!in_array($mode,['in','out'],true)) throw new InvalidArgumentException('Pilih absen masuk atau pulang.');
        $match=face_best(profiles($db),face_vector($body['descriptor']??null));
        if (!$match||$match['employee_id']!==$proof['id']) throw new InvalidArgumentException('Wajah berubah. Ulangi pemindaian.');
        $id=$proof['id'];
        $image=$body['image']??'';
        if (!is_string($image)||strpos($image,'data:image/jpeg;base64,')!==0) throw new InvalidArgumentException('Foto presensi tidak tersedia.');
        $binary=base64_decode(substr($image,23),true); $info=$binary ? @getimagesizefromstring($binary) : false;
        if (!$info||$info[2]!==IMAGETYPE_JPEG||strlen($binary)>1000000||$info[0]>1920||$info[1]>1920) throw new InvalidArgumentException('Foto presensi tidak valid.');
        $db->begin_transaction();
        face_rows($db,'SELECT id FROM pegawai WHERE id=? FOR UPDATE',[$id]);
        $person=employee($db,$id);
        $active=face_rows($db,'SELECT * FROM temporary_presensi WHERE id=? FOR UPDATE',[$id]);
        $now=new DateTimeImmutable('now',new DateTimeZone('Asia/Jakarta'));
        if ($mode==='in') {
            if($active){
                $oldShifts=face_rows($db,'SELECT shift,jam_masuk,jam_pulang FROM jam_masuk');
                if(count($active)!==1 || !face_can_restart($active[0],$oldShifts,$now))throw new InvalidArgumentException('Anda sudah absen masuk hari ini atau shift sebelumnya belum berakhir. Gunakan Absen Pulang.');
            }
            $hour=$body['jam_masuk']??'';
            if (!is_string($hour)||!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]$/D',$hour)) throw new InvalidArgumentException('Pilih jadwal masuk dan pulang.');
            $chosen=$body['shift']??'';
            if(!is_string($chosen))throw new InvalidArgumentException('Pilihan jadwal tidak valid.');
            $shifts=$chosen!==''?face_rows($db,'SELECT * FROM jam_masuk WHERE shift=? AND jam_masuk=?',[$chosen,$hour]):face_rows($db,'SELECT * FROM jam_masuk WHERE jam_masuk=?',[$hour]);
            if (!$shifts) throw new InvalidArgumentException('Jadwal tidak tersedia pada tabel jam_masuk. Muat ulang lalu pilih jadwal kembali.');
            if (count($shifts)>1) throw new InvalidArgumentException('Ada beberapa jadwal dengan jam masuk sama. Pilih pasangan jam masuk dan pulang beserta shift.');
            $shift=$shifts[0]; $scheduled=face_start_time($now,$shift['jam_masuk'],$shift['jam_pulang']);
            // Completed sessions do not block another shift on the same day.
            // The legacy recap primary key is (id, jam_datang), with second precision.
            $previous=face_rows($db,'SELECT jam_datang FROM rekap_presensi WHERE id=? AND jam_datang=?',[$id,$now->format('Y-m-d H:i:s')]);
            if ($previous) throw new InvalidArgumentException('Presensi sebelumnya baru selesai. Tunggu sebentar lalu pindai ulang untuk masuk kembali.');
            $settings=face_rows($db,'SELECT toleransi,terlambat1,terlambat2 FROM set_keterlambatan LIMIT 1');
            if (!$settings) throw new InvalidArgumentException('Pengaturan keterlambatan belum tersedia di SIMRS.');
            $late=max(0,$now->getTimestamp()-$scheduled->getTimestamp());
            $status=face_arrival_status($late,$settings[0]); $lateText=$status==='Tepat Waktu'?'':face_hms($late);
        } else {
            if (!$active) throw new InvalidArgumentException('Belum ada absen masuk. Lakukan Absen Masuk terlebih dahulu.');
            $entry=$active[0];
            $shifts=face_rows($db,'SELECT * FROM jam_masuk WHERE shift=?',[$entry['shift']]);
            if (!$shifts) throw new InvalidArgumentException('Jadwal shift masuk tidak ditemukan. Hubungi admin.');
            $shift=$shifts[0]; $started=new DateTimeImmutable($entry['jam_datang'],$now->getTimezone());
            $scheduled=face_start_time($started,$shift['jam_masuk'],$shift['jam_pulang']);
            $end=new DateTimeImmutable($scheduled->format('Y-m-d').' '.$shift['jam_pulang'],$now->getTimezone());
            if ($shift['jam_pulang']<=$shift['jam_masuk']) $end=$end->modify('+1 day');
            $status=trim($entry['status']); if ($now<$end && strpos($status,'PSW')===false) $status.=' & PSW';
        }
        $file=bin2hex(random_bytes(20)).'.jpg'; $photoPath=$photoDirectory.'/'.$file;
        if (file_put_contents($photoPath,$binary,LOCK_EX)===false) throw new RuntimeException('Foto tidak dapat disimpan.');
        $photo='api-face.php?action=photo&file='.$file;
        if ($mode==='in') {
            if($active){
                $old=$active[0];
                face_query($db,'INSERT INTO rekap_presensi(id,shift,jam_datang,jam_pulang,status,keterlambatan,durasi,keterangan,photo) VALUES (?,?,?,NULL,?,?,NULL,?,?)',[$id,$old['shift'],$old['jam_datang'],$old['status'],$old['keterlambatan'],'Belum absen pulang; masuk kembali pada '.$now->format('Y-m-d H:i:s'),$old['photo']]);
                face_query($db,'DELETE FROM temporary_presensi WHERE id=?',[$id]);
                face_query($db,'INSERT INTO presensi_face_audit(employee_id,event,created_at) VALUES (?,?,NOW())',[$id,'missing_clock_out']);
            }
            face_query($db,'INSERT INTO temporary_presensi(id,shift,jam_datang,jam_pulang,status,keterlambatan,durasi,photo) VALUES (?,?,?,NULL,?,?,?,?)',[$id,$shift['shift'],$now->format('Y-m-d H:i:s'),$status,$lateText,'',$photo]);
        } else {
            face_query($db,'INSERT INTO rekap_presensi(id,shift,jam_datang,jam_pulang,status,keterlambatan,durasi,keterangan,photo) VALUES (?,?,?,?,?,?,?,?,?)',[$id,$entry['shift'],$entry['jam_datang'],$now->format('Y-m-d H:i:s'),$status,$entry['keterlambatan'],face_hms($now->getTimestamp()-$started->getTimestamp()),'Presensi wajah',$photo]);
            face_query($db,'DELETE FROM temporary_presensi WHERE id=?',[$id]);
        }
        face_query($db,'INSERT INTO presensi_face_audit(employee_id,event,created_at) VALUES (?,?,NOW())',[$id,$mode==='in'?'clock_in':'clock_out']);
        $db->commit(); $photoPath=null;
        respond(['ok'=>true,'message'=>'Absen '.($mode==='in'?'masuk':'pulang').' '.$person['nama'].' berhasil dicatat pada '.$now->format('H:i:s').' WIB.','status'=>$status]);
    }
    if ($action==='photo') {
        admin_required(); $file=$_GET['file']??'';
        if (!is_string($file)||!preg_match('/^[a-f0-9]{40}\.jpg$/D',$file)||!is_file($photoDirectory.'/'.$file)) respond(['error'=>'Foto tidak ditemukan.'],404);
        header('Content-Type: image/jpeg'); readfile($photoDirectory.'/'.$file); exit;
    }
    respond(['error'=>'Endpoint tidak ditemukan.'],404);
} catch (Throwable $error) {
    if ($db) { try { $db->rollback(); } catch(Throwable $ignored) {} }
    if ($photoPath && is_file($photoPath)) unlink($photoPath);
    if ($error instanceof InvalidArgumentException) respond(['error'=>$error->getMessage()],422);
    error_log('Presensi wajah: '.$error->getMessage());
    respond(['error'=>'Proses gagal. Periksa koneksi database, migrasi dan izin penyimpanan pada server.'],500);
}
