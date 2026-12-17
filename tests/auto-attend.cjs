const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const source=fs.readFileSync(require('node:path').join(__dirname,'../js/face-presensi.js'),'utf8');
const logic=source.slice(source.indexOf('  function updateAttendance()'),source.indexOf('  function updateEnroll()'));
(async()=>{
 await vm.runInNewContext(`(async()=>{
 let admin=false,busy=false,attendanceHalted=false,completedFace=null,emptyFrames=0,nextMatch=0,mode='in',expires=Date.now()+100000,match;
 let calls=[],fail=false,toasts=0;
 const nodes={'attendance-shift':{value:'Pagi'},'attendance-state':{},'attendance-save':{}};
 const $=id=>nodes[id],status=()=>{},message=()=>{};
 const clearIdentity=()=>{match=null;};
 const showAttendanceToast=()=>{toasts++;};
 const api=async(action,body)=>{calls.push(body);await Promise.resolve();if(fail)throw Error('network');return {message:'ok',status:'ok'};};
 const fresh=()=>({image:'jpeg',descriptor:[.1],token:'one-use',active:null,shifts:[{shift:'Pagi',jam_masuk:'07:00:00'}],schedule:{source:'jadwal_pegawai'}});
 ${logic}
 match=fresh();await Promise.all([submitAttendance(),submitAttendance()]);
 assert.equal(calls.length,1);assert.equal(toasts,1);assert.ok(completedFace);assert.equal(match,null);
 match=fresh();nodes['attendance-shift'].value='';await submitAttendance();assert.equal(calls.length,1,'No schedule must wait');
 nodes['attendance-shift'].value='Pagi';match.active={can_restart:false};await submitAttendance();assert.equal(calls.length,1,'Active session must block another entry');
 mode='out';match=fresh();await submitAttendance();assert.equal(calls.length,1,'No active entry blocks exit');
 match.active={shift:'Pagi'};await submitAttendance();assert.equal(calls.length,2);assert.equal(calls[1].mode,'out');
 mode='in';match=fresh();fail=true;await submitAttendance();assert.equal(attendanceHalted,true);assert.equal(toasts,2);
 match=fresh();await submitAttendance();assert.equal(calls.length,3,'No silent retry after failed request');
 })()`,{assert});
 console.log('PASS: automatic entry/exit, in-flight duplicate guard, missing schedule, active session and failure retry protection.');
})().catch(e=>{console.error(e);process.exitCode=1;});
