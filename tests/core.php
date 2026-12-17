<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../face-core.php';
function check($value,$message){if(!$value)throw new RuntimeException($message);}
$v=array_fill(0,128,0.1);$w=array_fill(0,128,-0.1);
check(face_distance($v,$v)===0.0,'identical vectors');
check(face_best([['employee_id'=>1,'descriptors'=>json_encode([$v,$v,$v])]],$v)['employee_id']===1,'known identity');
check(face_best([['employee_id'=>1,'descriptors'=>json_encode([$v,$v,$v])]],$w)===null,'unknown identity');
check(face_best([['employee_id'=>1,'descriptors'=>json_encode([$v])],['employee_id'=>2,'descriptors'=>json_encode([$v])]],$v)===null,'ambiguous identity');
try{face_vector(array_fill(0,128,0));throw new RuntimeException('zero vector accepted');}catch(InvalidArgumentException $expected){}
$tz=new DateTimeZone('Asia/Jakarta');
check(face_start_time(new DateTimeImmutable('2026-12-02 01:00:00',$tz),'21:00:00','07:00:00')->format('Y-m-d H:i:s')==='2026-12-01 21:00:00','overnight shift');
check(face_start_time(new DateTimeImmutable('2026-12-02 08:00:00',$tz),'07:00:00','14:00:00')->format('Y-m-d H:i:s')==='2026-12-02 07:00:00','day shift');
$s=['toleransi'=>5,'terlambat1'=>15,'terlambat2'=>30];
check(face_arrival_status(300,$s)==='Tepat Waktu','tolerance boundary');
check(face_arrival_status(301,$s)==='Terlambat Toleransi','tolerance exceeded');
check(face_arrival_status(901,$s)==='Terlambat I','first late threshold');
check(face_arrival_status(1801,$s)==='Terlambat II','second late threshold');
check(face_hms(90061)==='25:01:01','duration over 24h');
echo "PASS: descriptor validation, known/unknown/ambiguous identity, overnight shift, late thresholds, duration.\n";
