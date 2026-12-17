<?php
// Internal functions only. Biometric templates never leave the server.
function face_query($db, $sql, $values = []) {
    $stmt = $db->prepare($sql);
    if ($values) {
        $types = str_repeat('s', count($values));
        $stmt->bind_param($types, ...$values);
    }
    $stmt->execute();
    return $stmt;
}
function face_rows($db, $sql, $values = []) { return face_query($db, $sql, $values)->get_result()->fetch_all(MYSQLI_ASSOC); }
function face_vector($value) {
    if (!is_array($value) || count($value) !== 128 || array_keys($value) !== range(0,127)) throw new InvalidArgumentException('Data pemindaian wajah tidak valid.');
    foreach ($value as $v) if (!is_numeric($v) || !is_finite((float)$v) || abs((float)$v) > 2) throw new InvalidArgumentException('Data wajah tidak valid.');
    $v = array_map('floatval', $value);
    $norm = sqrt(array_sum(array_map(function($x) { return $x*$x; }, $v)));
    if ($norm < 0.1 || $norm > 5) throw new InvalidArgumentException('Data wajah kosong atau rusak.');
    return $v;
}
function face_distance($a, $b) {
    $sum=0; foreach ($a as $i=>$v) $sum+=($v-$b[$i])*($v-$b[$i]); return sqrt($sum);
}
function face_rank($profiles, $descriptor) {
    $scores=[];
    foreach ($profiles as $p) {
        $samples=json_decode($p['descriptors'],true);
        if (!is_array($samples) || !$samples) continue;
        $distances=array_map(function($v) use ($descriptor) { return face_distance($descriptor,$v); },$samples);
        $scores[]=['employee_id'=>(int)$p['employee_id'],'distance'=>array_sum($distances)/count($distances)];
    }
    usort($scores,function($a,$b){return $a['distance']<=>$b['distance'];});
    return $scores;
}
function face_best($profiles, $descriptor) {
    $scores=face_rank($profiles,$descriptor);
    if (!$scores || $scores[0]['distance'] > 0.48) return null;
    if (isset($scores[1]) && $scores[1]['distance']-$scores[0]['distance'] < 0.06) return null;
    return $scores[0];
}
function face_hms($seconds) { $seconds=max(0,(int)$seconds); return sprintf('%02d:%02d:%02d',floor($seconds/3600),floor(($seconds%3600)/60),$seconds%60); }
function face_start_time($now, $start, $end) {
    $date=$now->format('Y-m-d');
    // Overnight shifts after midnight belong to the previous start date.
    if ($end <= $start && $now->format('H:i:s') <= $end) $date=$now->modify('-1 day')->format('Y-m-d');
    return new DateTimeImmutable($date.' '.$start, $now->getTimezone());
}
function face_arrival_status($seconds, $settings) {
    if ($seconds <= (int)$settings['toleransi']*60) return 'Tepat Waktu';
    if ($seconds > (int)$settings['terlambat2']*60) return 'Terlambat II';
    if ($seconds > (int)$settings['terlambat1']*60) return 'Terlambat I';
    return 'Terlambat Toleransi';
}
function face_can_restart($entry,$shifts,$now) {
    if(!$entry || empty($entry['jam_datang']))return false;
    $started=new DateTimeImmutable($entry['jam_datang'],$now->getTimezone());
    if($started->format('Y-m-d') >= $now->format('Y-m-d'))return false;
    $found=false;
    foreach($shifts as $shift){
        if($shift['shift']!==$entry['shift'])continue;
        $found=true;
        $scheduled=face_start_time($started,$shift['jam_masuk'],$shift['jam_pulang']);
        $end=new DateTimeImmutable($scheduled->format('Y-m-d').' '.$shift['jam_pulang'],$now->getTimezone());
        if($shift['jam_pulang']<=$shift['jam_masuk'])$end=$end->modify('+1 day');
        if($now<=$end)return false;
    }
    return $found;
}
function face_pick_schedule($assignments,$shifts,$completed,$now) {
    $candidates=[];
    foreach($assignments as $assignment){
        foreach($shifts as $shift){
            if($shift['shift']!==trim((string)$assignment['shift']) || in_array($shift['shift'],$completed,true))continue;
            if(isset($candidates[$shift['shift']]))continue;
            $start=new DateTimeImmutable($now->format('Y-m-d').' '.$shift['jam_masuk'],$now->getTimezone());
            $candidates[$shift['shift']]=['shift'=>$shift['shift'],'source'=>$assignment['source'],'distance'=>abs($now->getTimestamp()-$start->getTimestamp())];
        }
    }
    $candidates=array_values($candidates);
    usort($candidates,function($a,$b){return ($a['distance']<=>$b['distance']) ?: strcmp($a['source'],$b['source']);});
    return $candidates[0]??null;
}
function face_employee_schedule($db,$id,$shifts,$now) {
    // Only the server's calendar date controls the dynamic column name.
    $column='h'.(int)$now->format('j');$assignments=[];
    foreach(['jadwal_pegawai','jadwal_tambahan'] as $table){
        foreach(face_rows($db,"SELECT `$column` AS shift FROM `$table` WHERE id=? AND tahun=? AND bulan=?",[$id,$now->format('Y'),$now->format('m')]) as $row){
            if(trim((string)$row['shift'])!=='')$assignments[]=['shift'=>$row['shift'],'source'=>$table];
        }
    }
    $start=$now->setTime(0,0);
    $completed=array_column(face_rows($db,'SELECT shift FROM rekap_presensi WHERE id=? AND jam_datang>=? AND jam_datang<?',[$id,$start->format('Y-m-d H:i:s'),$start->modify('+1 day')->format('Y-m-d H:i:s')]),'shift');
    return face_pick_schedule($assignments,$shifts,$completed,$now);
}
