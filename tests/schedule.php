<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../face-core.php';
function schedule_check($value,$message){if(!$value)throw new RuntimeException($message);}
$tz=new DateTimeZone('Asia/Jakarta');
$assignments=[['shift'=>'Pagi','source'=>'jadwal_pegawai'],['shift'=>'Siang','source'=>'jadwal_tambahan']];
$shifts=[['shift'=>'Pagi','jam_masuk'=>'07:00:00'],['shift'=>'Siang','jam_masuk'=>'14:00:00']];
foreach(['2024-02-29','2026-12-31','2027-01-01'] as $date){
    $now=new DateTimeImmutable($date.' 06:50:00',$tz);
    schedule_check(face_pick_schedule($assignments,$shifts,[],$now)['shift']==='Pagi','Primary schedule near scan time');
    schedule_check(face_pick_schedule($assignments,$shifts,['Pagi'],$now)['source']==='jadwal_tambahan','Additional schedule after completed primary');
    schedule_check(face_pick_schedule($assignments,$shifts,['Pagi','Siang'],$now)===null,'No automatic reuse of completed schedules');
    schedule_check(face_pick_schedule([],$shifts,[],$now)===null,'Missing schedule has no arbitrary default');
    schedule_check(face_pick_schedule([['shift'=>'Unknown','source'=>'jadwal_pegawai']],$shifts,[],$now)===null,'Unknown shift ignored');
    schedule_check(face_pick_schedule($assignments,$shifts,[],$now->setTime(13,50))['shift']==='Siang','Nearest additional schedule');
}
echo "PASS: schedule selection, additional shift, completed exclusion, missing/unknown shift.\n";
