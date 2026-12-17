<?php
// Active motion challenge, not a certified presentation-attack detector.
function live_new($now, $descriptor) {
    $turn=random_int(0,1)?'left':'right';
    $steps=['center',$turn,'center'];
    return ['id'=>bin2hex(random_bytes(24)),'started'=>$now,'last'=>$now,'steps'=>$steps,'step'=>0,'hold'=>0,'hold_since'=>0,'descriptor'=>$descriptor];
}
function live_hint($state) {
    $step=$state['steps'][$state['step']]??'done';
    $prefix='Langkah '.($state['step']+1).' dari '.count($state['steps']).': ';
    return ($step==='done'?'':$prefix).['center'=>'Hadap lurus ke kamera. Tahan sampai instruksi berubah.','left'=>'Tolehkan sedikit ke kiri Anda. Tahan sampai instruksi berubah.','right'=>'Tolehkan sedikit ke kanan Anda. Tahan sampai instruksi berubah.','done'=>'Gerakan berhasil. Sedang mencocokkan wajah pegawai...'][''.$step];
}
function live_metrics($points) {
    if(!is_array($points)||count($points)!==68)throw new InvalidArgumentException('Titik wajah tidak tersedia. Gunakan pencahayaan yang lebih terang.');
    foreach($points as $p) {
        if(!is_array($p)||count($p)!==2||!isset($p[0],$p[1])||!is_numeric($p[0])||!is_numeric($p[1])||!is_finite((float)$p[0])||!is_finite((float)$p[1])||$p[0]<0||$p[0]>1||$p[1]<0||$p[1]>1)throw new InvalidArgumentException('Titik wajah tidak valid.');
    }
    // Normalize coordinates with the 640x480 frame's aspect ratio.
    $p=array_map(function($p){return [(float)$p[0]*640,(float)$p[1]*480];},$points);
    $dist=function($a,$b){return hypot($a[0]-$b[0],$a[1]-$b[1]);};
    $eyes=[];$ears=[];
    foreach([36,42] as $i){
        $width=$dist($p[$i],$p[$i+3]);if($width<8)throw new InvalidArgumentException('Dekatkan wajah ke kamera.');
        $ears[]=($dist($p[$i+1],$p[$i+5])+$dist($p[$i+2],$p[$i+4]))/(2*$width);
        $eyes[]=[($p[$i][0]+$p[$i+3][0])/2,($p[$i][1]+$p[$i+3][1])/2];
    }
    $dx=$eyes[1][0]-$eyes[0][0];$dy=$eyes[1][1]-$eyes[0][1];$length2=$dx*$dx+$dy*$dy;
    if($length2<900)throw new InvalidArgumentException('Wajah terlalu kecil untuk pemeriksaan gerakan.');
    $yaw=(($p[30][0]-($eyes[0][0]+$eyes[1][0])/2)*$dx+($p[30][1]-($eyes[0][1]+$eyes[1][1])/2)*$dy)/$length2;
    return ['left'=>$ears[0],'right'=>$ears[1],'yaw'=>$yaw];
}
function live_step(&$state,$points,$descriptor,$now) {
    if(count($state['steps'])!==3 || $state['steps'][0]!=='center' || !in_array($state['steps'][1],['left','right'],true) || $state['steps'][2]!=='center')throw new InvalidArgumentException('Pemeriksaan diperbarui. Pindai ulang untuk menggunakan instruksi gerakan kepala.');
    if($now-$state['started']>75 || $now-$state['last']>8)throw new InvalidArgumentException('Pemeriksaan gerakan terputus atau kedaluwarsa. Pemeriksaan akan diulang otomatis.');
    if(face_distance($state['descriptor'],$descriptor)>0.5)throw new InvalidArgumentException('Wajah berubah selama pemeriksaan. Pindai ulang dengan orang yang sama.');
    if($now-$state['last']<0.08)return false;
    // Preserve completed steps on a short interruption, but require fresh,
    // consecutive evidence for the current movement after a longer frame gap.
    if($now-$state['last']>1.5){$state['hold']=0;$state['hold_since']=0;}
    $state['last']=$now;
    $m=live_metrics($points);$step=$state['steps'][$state['step']];
    $center=abs($m['yaw'])<0.16;
    $target=false;
    if($step==='center')$target=$center;
    if($step==='left')$target=$m['yaw']>0.20 && $m['yaw']<0.65;
    if($step==='right')$target=$m['yaw']< -0.20 && $m['yaw']> -0.65;
    if(!$target){$state['hold']=0;$state['hold_since']=0;return false;}
    if(!$state['hold'])$state['hold_since']=$now;
    $state['hold']++;
    if($state['hold']<2 || $now-$state['hold_since']<0.20)return false;
    if($state['step']===count($state['steps'])-1 && $now-$state['started']<2)return false;
    $state['hold']=0;$state['hold_since']=0;
    $state['step']++;
    if($state['step']>=count($state['steps'])) {
        return true;
    }
    return false;
}
