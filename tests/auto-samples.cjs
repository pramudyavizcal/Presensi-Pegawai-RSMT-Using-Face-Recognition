// Synthetic landmarks exercise automatic enrollment without a camera or database.
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const source=fs.readFileSync(require('node:path').join(__dirname,'../js/face-presensi.js'),'utf8');
const logic=source.slice(source.indexOf('  let sampleHoldSince'),source.indexOf('  let employees ='));
vm.runInNewContext(`
let now=10000, samples=[], selected='', stable=3;
let employees=[{id:1,stts_aktif:'AKTIF'}];
const Date={now:()=>now};
const badge={textContent:''};
const $=()=>badge, status=()=>{};
const distance=(a,b)=>Math.sqrt(a.reduce((sum,v,i)=>sum+(v-b[i])**2,0));
${logic}
function face(yaw=0,value=.1){
 const p=Array.from({length:68},()=>({x:320,y:240}));
 p[36]={x:230,y:180};p[39]={x:270,y:180};
 p[42]={x:370,y:180};p[45]={x:410,y:180};
 p[30]={x:320+yaw*140,y:250};
 return {descriptor:Array(128).fill(value),landmarks:{positions:p}};
}
function hold(yaw,value=.1){for(let i=0;i<5;i++){now+=400;autoCaptureSample(face(yaw,value));}}
hold(0);assert.equal(samples.length,0,'No employee selected');
selected='1';resetEnrollmentSamples();now+=1500;
hold(.25);assert.equal(samples.length,0,'Incorrect first pose');
hold(0);assert.equal(samples.length,1,'Automatic front sample');
now+=1600;hold(0);assert.equal(samples.length,1,'Must change pose');
hold(.25,-.1);assert.equal(samples.length,1,'Different identity rejected');
hold(.25);assert.equal(samples.length,2,'Automatic left sample');
now+=1600;hold(-.25);assert.equal(samples.length,3,'Automatic right sample');
hold(-.25);assert.equal(samples.length,3,'Stops at three');
resetEnrollmentSamples();employees[0].updated_at='registered';now+=2000;
hold(0);assert.equal(samples.length,0,'Registered employee cannot be captured again');
employees[0].updated_at=null;resetEnrollmentSamples();now+=2000;
autoCaptureSample(face());now+=400;autoCaptureSample(face());resetSampleHold();
now+=400;autoCaptureSample(face());assert.equal(samples.length,0,'Interrupted hold must start again');
`,{assert});
console.log('PASS: automatic three-pose enrollment, selection/identity/registration guards, interruption and sample limit.');
