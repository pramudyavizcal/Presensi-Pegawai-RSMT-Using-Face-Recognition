// Runs against a temporary database. Never enrolls faces in the live sik database.
const {spawn,execFileSync}=require('node:child_process');
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const root=path.resolve(__dirname,'..'),php='C:/xampp/php/php.exe';
const photoDir=fs.mkdtempSync(path.join(require('node:os').tmpdir(),'presensi-face-test-'));
const env={...process.env,PRESENSI_DATABASE:'presensi_face_test_'+Date.now(),PRESENSI_PHOTO_DIR:photoDir};
let server;
const origin='http://127.0.0.1:18765/api-face.php';
let cookie='',csrf='';
async function req(action,body,expected=200,token=csrf){
  const r=await fetch(origin+'?action='+action,{method:body===undefined?'GET':'POST',headers:{Cookie:cookie,...(body===undefined?{}:{'Content-Type':'application/json','X-CSRF-Token':token})},body:body===undefined?undefined:JSON.stringify(body)});
  const set=r.headers.get('set-cookie');if(set)cookie=set.split(';')[0];
  const text=await r.text();let data;try{data=JSON.parse(text);}catch{throw new Error('Non JSON: '+text.slice(0,300));}
  assert.equal(r.status,expected,`${action}: ${text}`);return data;
}
function livePoints(instruction){
 const ear=.30;
 const yaw=/ke kiri/.test(instruction)?.3:(/ke kanan/.test(instruction)?-.3:0);
 const p=Array.from({length:68},()=>[.5,.5]),h=ear/18.75;
 for(const [i,x] of [[36,.4],[42,.6]]){p[i]=[x-.04,.4];p[i+1]=[x-.02,.4-h];p[i+2]=[x+.02,.4-h];p[i+3]=[x+.04,.4];p[i+4]=[x+.02,.4+h];p[i+5]=[x-.02,.4+h];}
 p[30]=[.5+yaw*.2,.55];return p;
}
async function recognize(body,expected=200){
 if(body.descriptor.length!==128)return req('recognize',body,expected);
 await req('recognize',body,422); // direct matching is forbidden
 const start=await req('live-start',body);let progress=start;
 for(let i=0;i<60 && !progress.done;i++){
  await new Promise(resolve=>setTimeout(resolve,220));
  progress=await req('live-step',{challenge:start.challenge,descriptor:body.descriptor,points:livePoints(progress.instruction)});
 }
 assert.ok(progress.done,'motion challenge must complete');
 const result=await req('recognize',{...body,liveness_ticket:progress.ticket},expected);
 if(!result.matched)await req('recognize',{...body,liveness_ticket:progress.ticket},422); // ticket cannot be replayed
 return result;
}
(async()=>{
try{
  const image='data:image/jpeg;base64,'+execFileSync(php,[path.join(__dirname,'fixture.php')],{env,encoding:'utf8'}).trim();
  server=spawn(php,['-S','127.0.0.1:18765','-t',root],{env,stdio:['ignore','ignore','pipe']});
  server.stderr.on('data',chunk=>{if(chunk.toString().includes('Presensi wajah:'))console.error(chunk.toString());});
  await new Promise((resolve,reject)=>{server.once('error',reject);setTimeout(resolve,1200);});
  const bootstrap=await req('bootstrap');csrf=bootstrap.csrf;assert.equal(bootstrap.profiles,0);
  await req('employees',undefined,401);await req('enroll',{},403,'wrong-token');
  await req('login',{username:'face-test-admin',password:'wrong'},401);
  await req('login',{username:'face-test-admin',password:'face-test-password'});
  assert.equal((await req('employees')).employees.length,1);
  const descriptor=Array.from({length:128},(_,i)=>Math.sin(i)*0.12);
  await req('enroll',{employee_id:1,card:'TEST-CARD-1',samples:[descriptor,descriptor,descriptor],consent:false},422);
  await req('enroll',{employee_id:1,card:'TEST-CARD-1',samples:[descriptor,descriptor,descriptor],consent:true});
  const replacement=descriptor.map(x=>x+0.2);
  const blocked=await req('enroll',{employee_id:1,card:'CHANGED-CARD',samples:[replacement,replacement,replacement],consent:true},422);
  assert.match(blocked.error,/Hapus data wajah sebelumnya/);
  assert.equal((await req('employees')).employees[0].kartu,'TEST-CARD-1');
  assert.equal((await recognize({descriptor:replacement})).matched,false);
  await recognize({descriptor:[0]},422);
  const other=descriptor.map(x=>x+0.2);assert.equal((await recognize({descriptor:other})).matched,false);
  let m=await recognize({descriptor});assert.equal(m.person.nama,'Pegawai Uji Wajah');assert.equal(m.person.kartu,'TEST-CARD-1');assert.equal(m.active,null);
  assert.equal(m.schedule.shift,'Pagi');assert.equal(m.schedule.source,'jadwal_pegawai');
  await req('attend',{mode:'out',token:m.token,descriptor,image},422);
  m=await recognize({descriptor});await req('attend',{mode:'in',jam_masuk:'23:59:00',token:m.token,descriptor,image},422);
  m=await recognize({descriptor});assert.equal(m.shifts.length,2);assert.equal(m.shifts.find(s=>s.shift==='Pagi2').jam_pulang,'15:00:00');
  await req('attend',{mode:'in',jam_masuk:'07:00:00',token:m.token,descriptor,image},422);
  execFileSync(php,[path.join(__dirname,'fixture.php'),'seed-unclosed'],{env});
  m=await recognize({descriptor});assert.equal(m.active.can_restart,true);const input={mode:'in',shift:'Pagi',jam_masuk:'07:00:00',token:m.token,descriptor,image};
  await req('attend',input);await req('attend',input,422);
  execFileSync(php,[path.join(__dirname,'fixture.php'),'check-unclosed'],{env});
  m=await recognize({descriptor});assert.equal(m.active.shift,'Pagi');await req('attend',{...input,token:m.token},422);
  m=await recognize({descriptor});await req('attend',{mode:'out',token:m.token,descriptor,image});
  m=await recognize({descriptor});assert.equal(m.active,null);assert.equal(m.schedule.shift,'Pagi2');assert.equal(m.schedule.source,'jadwal_tambahan');await req('attend',{...input,token:m.token});
  m=await recognize({descriptor});await req('attend',{...input,token:m.token},422);
  m=await recognize({descriptor});await req('attend',{mode:'out',token:m.token,descriptor,image});
  execFileSync(php,[path.join(__dirname,'fixture.php'),'check-repeat'],{env});
  await req('remove',{employee_id:1});assert.equal((await recognize({descriptor})).matched,false);
  await req('enroll',{employee_id:1,card:'TEST-CARD-1',samples:[replacement,replacement,replacement],consent:true});
  assert.equal((await recognize({descriptor:replacement})).matched,true);
  assert.equal((await recognize({descriptor})).matched,false);
  await req('logout',{});await req('employees',undefined,401);
  console.log('PASS: auth, CSRF, enrollment, matching, auto identity, clock-in/out, shift validation, duplicate/replay rejection, deletion, logout.');
}finally{
  if(server){server.kill();await new Promise(resolve=>server.once('exit',resolve));}
  execFileSync(php,[path.join(__dirname,'fixture.php'),'drop'],{env});
  for(const file of fs.readdirSync(photoDir))if(/^[a-f0-9]{40}\.jpg$/.test(file))fs.unlinkSync(path.join(photoDir,file));
  fs.rmdirSync(photoDir);
}
})().catch(e=>{console.error(e);process.exitCode=1;});
