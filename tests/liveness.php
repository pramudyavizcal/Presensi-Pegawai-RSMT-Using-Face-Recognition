<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../face-core.php';require __DIR__.'/../face-liveness.php';
function expect_live($v,$text){if(!$v)throw new RuntimeException($text);}
function points_live($ear=0.30,$yaw=0){
    $p=array_fill(0,68,[0.5,0.5]);$h=$ear/18.75;
    foreach([36=>0.4,42=>0.6] as $i=>$x){$p[$i]=[$x-.04,.4];$p[$i+1]=[$x-.02,.4-$h];$p[$i+2]=[$x+.02,.4-$h];$p[$i+3]=[$x+.04,.4];$p[$i+4]=[$x+.02,.4+$h];$p[$i+5]=[$x-.02,.4+$h];}
    $p[30]=[.5+$yaw*.2,.55];return $p;
}
$d=array_fill(0,128,0.1);
$s=live_new(100,$d);$s['steps']=['center','left','center'];
foreach([100.1,100.4] as $now)live_step($s,points_live(),$d,$now);
foreach([100.5,100.8] as $now)live_step($s,points_live(.3,-.3),$d,$now);
expect_live($s['step']===1,'Wrong turn direction must not pass');
foreach([100.9,101.2] as $now)live_step($s,points_live(.3,.3),$d,$now);
foreach([101.3,101.6] as $now)expect_live(!live_step($s,points_live(),$d,$now),'Final position waits for minimum duration');
expect_live(live_step($s,points_live(),$d,102.1),'Final position completes after minimum duration without restarting');
for($trial=0;$trial<10;$trial++){
 $s=live_new(100,$d);$done=false;
 expect_live(count($s['steps'])===3 && in_array($s['steps'][1],['left','right'],true),'Generated challenge contains only center and head turn');
 for($i=1;$i<90;$i++)$done=live_step($s,points_live(),$d,100+$i*.4);
 expect_live(!$done,'A static photo must not finish a challenge');
}
foreach([['center','left','center'],['center','right','center']] as $steps){
 $s=live_new(100,$d);$s['steps']=$steps;$now=100;$done=false;
 for($i=0;$i<40 && !$done;$i++){
  $step=$s['steps'][$s['step']];$ear=.06;$yaw=$step==='left'?.3:($step==='right'?-.3:0);
  $now+=.4;$done=live_step($s,points_live($ear,$yaw),$d,$now);
 }
 expect_live($done,'Valid movement sequence must finish');
}
$s=live_new(100,$d);
// A slow frame must retain completed steps without completing a stale hold.
$s['steps']=['center','left','center'];
live_step($s,points_live(),$d,100.4);
live_step($s,points_live(),$d,100.8);
expect_live($s['step']===1,'Center calibration completed');
live_step($s,points_live(.06,.3),$d,101.2);
live_step($s,points_live(.06,.3),$d,105.2);
expect_live($s['step']===1 && $s['hold']===1,'Slow processing retains progress but resets stale turn hold');
live_step($s,points_live(.06,.3),$d,105.6);
expect_live($s['step']===2,'Fresh head turn can continue after interruption');
try{live_step($s,points_live(),$d,114);throw new RuntimeException('long interruption accepted');}catch(InvalidArgumentException $expected){}
$s=live_new(100,$d);$s['last']=175;
try{live_step($s,points_live(),$d,176);throw new RuntimeException('expired challenge accepted');}catch(InvalidArgumentException $expected){}
$s=live_new(100,$d);
try{live_step($s,points_live(),array_fill(0,128,-.1),100.4);throw new RuntimeException('different face accepted');}catch(InvalidArgumentException $expected){}
$m=live_metrics(points_live());$translated=array_map(function($p){return [$p[0]+.05,$p[1]+.05];},points_live());$n=live_metrics($translated);
expect_live(abs($m['left']-$n['left'])<.0001 && abs($m['yaw']-$n['yaw'])<.0001,'Moving a flat photo must not create eye or pose changes');
echo "PASS: static landmarks rejected, translation invariant, head-turn sequences without eye-open requirements accepted, stale and changed identities rejected. Synthetic tests, not real-world PAD validation.\n";
