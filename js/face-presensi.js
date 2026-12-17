/* face-api.js 0.22.2: descriptors are matched on the local PHP server. */
(() => {
  'use strict';
  const app = document.getElementById('face-app');
  if (!app) return;
  const $ = id => document.getElementById(id), admin = app.dataset.mode === 'admin';
  let csrf = '', stream = null, running = false, loaded = false, timer = null, cameraGeneration = 0;
  let starting = false, resumeCamera = false;
  let liveChallenge = null;
  let lastFace = null, lastSeen = 0, stable = 0, previous = null, samples = [];
  let sampleHoldSince = 0, sampleFrames = 0, sampleReadyAt = 0, enrollmentRevision = 0;
  function resetSampleHold() { sampleHoldSince=0; sampleFrames=0; }
  function resetEnrollmentSamples() { samples=[]; resetSampleHold(); sampleReadyAt=Date.now()+1200; enrollmentRevision++; }
  function autoCaptureSample(face) {
    const person=employees.find(p=>String(p.id)===selected);
    if(!person || person.stts_aktif!=='AKTIF'){resetSampleHold();status('Pilih pegawai terlebih dahulu untuk mengambil sampel otomatis.');return;}
    if(person.updated_at){resetSampleHold();status('Wajah pegawai sudah terdaftar. Hapus data wajah lama sebelum mendaftar ulang.');return;}
    if(samples.length===3){status('Tiga sampel berhasil diambil otomatis. Periksa identitas, centang persetujuan, lalu simpan pendaftaran.');return;}
    const instructions=['Hadap lurus ke kamera','Tolehkan sedikit ke kiri Anda','Tolehkan sedikit ke kanan Anda'];
    const hint=`Sampel ${samples.length+1}/3: ${instructions[samples.length]}.`;
    const descriptor=Array.from(face.descriptor), p=face.landmarks.positions;
    const eye=i=>({x:(p[i].x+p[i+3].x)/2,y:(p[i].y+p[i+3].y)/2});
    const a=eye(36), b=eye(42), dx=b.x-a.x, dy=b.y-a.y, length2=dx*dx+dy*dy;
    const yaw=((p[30].x-(a.x+b.x)/2)*dx+(p[30].y-(a.y+b.y)/2)*dy)/length2;
    const pose=length2>=900 && (samples.length===0?Math.abs(yaw)<.12:samples.length===1?yaw>.12 && yaw<.45:yaw<-.12 && yaw>-.45);
    if(samples.some(s=>distance(s,descriptor)>.45)){resetSampleHold();status('Wajah berbeda atau sudut terlalu jauh. Gunakan orang yang sama dan tolehkan sedikit saja.');return;}
    if(Date.now()<sampleReadyAt || !pose || stable<2){resetSampleHold();status(hint+' Sampel akan diambil otomatis saat posisi stabil.');return;}
    if(!sampleFrames)sampleHoldSince=Date.now();
    sampleFrames++;
    status(hint+' Tahan posisi sebentar...');
    if(sampleFrames<3 || Date.now()-sampleHoldSince<900)return;
    samples.push(descriptor);resetSampleHold();sampleReadyAt=Date.now()+1500;
    $('camera-badge').textContent=`${samples.length}/3 sampel tersimpan`;
    status(samples.length===3?'Tiga sampel berhasil diambil otomatis. Periksa identitas, centang persetujuan, lalu simpan pendaftaran.':`Sampel ${samples.length} berhasil. ${instructions[samples.length]} untuk sampel berikutnya.`);
  }
  let employees = [], selected = '', match = null, expires = 0, nextMatch = 0, mode = 'in', busy = false;
  let attendanceHalted=false, completedFace=null, emptyFrames=0;
  const video = $('face-video');
  const distance = (a,b) => Math.sqrt(a.reduce((sum,v,i) => sum + (v-b[i])**2,0));
  function message(text, error = false) { $('face-message').textContent = text; $('face-message').classList.toggle('error',error); $('face-message').hidden = !text; }
  let toastTimer;
  function closeAttendanceToast() {
    clearTimeout(toastTimer);
    const toast=$('attendance-toast');
    if(toast.contains(document.activeElement)) $('scan-reset').focus();
    toast.hidden=true;
  }
  function showAttendanceToast(result, attendanceMode) {
    const toast=$('attendance-toast');
    clearTimeout(toastTimer);
    message('');
    toast.hidden=true;
    $('attendance-toast-title').textContent=attendanceMode==='in'?'Absen masuk berhasil!':'Absen pulang berhasil!';
    $('attendance-toast-message').textContent=result.message;
    $('attendance-toast-status').textContent='Status: '+result.status;
    toast.hidden=false;
    toast.getAnimations({subtree:true}).forEach(animation=>{animation.cancel();animation.play();});
    const dismiss=()=>{
      if(toast.matches(':hover') || toast.contains(document.activeElement)){toastTimer=setTimeout(dismiss,1000);return;}
      closeAttendanceToast();
    };
    toastTimer=setTimeout(dismiss,5000);
  }

  function status(text) { if ($('scan-status').textContent !== text) $('scan-status').textContent = text; }
  async function api(action, body) {
    const controller = new AbortController(), timeout = setTimeout(() => controller.abort(),20000);
    try {
      const response = await fetch(`api-face.php?action=${action}`, { method:body === undefined ? 'GET':'POST', credentials:'same-origin', cache:'no-store', signal:controller.signal, headers:body === undefined ? {} : {'Content-Type':'application/json','X-CSRF-Token':csrf}, body:body === undefined ? undefined : JSON.stringify(body) });
      const data = await response.json();
      if (!response.ok) {
        if (response.status===401 && admin && action!=='login') setAdmin(false);
        throw new Error(data.error || 'Permintaan gagal.');
      }
      return data;
    } catch(error) { if(error.name==='AbortError') throw new Error('Server belum merespons. Periksa riwayat presensi sebelum mencoba ulang.'); throw error; }
    finally { clearTimeout(timeout); }
  }
  function setAdmin(value) {
    $('admin-login').hidden=value; $('admin-tools').hidden=!value; $('face-workspace').hidden=!value; $('employee-directory').hidden=!value;
    if(!value){ resumeCamera=false; stopCamera(); employees=[]; selected=''; $('employee-table').replaceChildren(); $('employee-select').replaceChildren(new Option('Pilih pegawai','')); }
  }
  function clearIdentity() {
    match=null; expires=0; liveChallenge=null;
    if(admin) return;
    $('face-capture').hidden=true; $('face-capture').removeAttribute('src');
    $('camera-badge').textContent=running?'Kamera aktif':'Belum aktif';
    $('face-name').value=''; $('face-card-number').value=''; $('employee-department').textContent='';
    $('attendance-shift').replaceChildren(new Option('Kenali wajah terlebih dahulu','')); $('attendance-shift').disabled=true;
    $('attendance-save').disabled=true;
    $('attendance-state').textContent='Belum ada wajah yang dikenali.';
  }
  function renderMatch() {
    $('attendance-shift-label').textContent=mode==='in'?'Jam masuk':'Jam pulang';
    if(!match) return;
    $('face-name').value=match.person.nama; $('face-card-number').value=match.person.kartu;
    $('employee-department').textContent=match.person.nama_departemen || match.person.departemen;
    const select=$('attendance-shift');
    select.replaceChildren(new Option(mode==='in'?'Pilih jam masuk':'Jam pulang belum tersedia',''));
    match.shifts.forEach(s=>select.add(new Option(mode==='in'?s.jam_masuk:s.jam_pulang,s.shift)));
    if(mode==='out' && match.active){ const found=match.shifts.find(s=>s.shift===match.active.shift); if(found)select.value=found.shift; }
    else select.value=match.selectedShift ?? match.schedule?.shift ?? '';
    select.disabled=mode==='out';
    updateAttendance();
  }
  function updateAttendance() {
    if(admin || !match)return;
    let allowed=Date.now()<expires && !!match.image;
    let hint=mode==='in'?(match.schedule?'Jam masuk terisi dari '+(match.schedule.source==='jadwal_tambahan'?'jadwal tambahan':'jadwal pegawai')+'. Presensi disimpan otomatis.':'Tidak ada jadwal yang belum digunakan hari ini. Pilih jam masuk; presensi akan langsung disimpan.'):'Jam pulang mengikuti jadwal saat masuk. Presensi disimpan otomatis.';
    if(mode==='in' && match.active){
      if(match.active.can_restart)hint='Presensi sebelumnya belum absen pulang. Pilih jam masuk hari ini; catatan lama disimpan sebagai belum absen pulang.';
      else {allowed=false;hint=`Sudah absen masuk pada ${match.active.jam_datang} (${match.active.shift}). Pilih Absen Pulang.`;}
    }
    if(mode==='out' && !match.active){allowed=false;hint='Belum ada absen masuk. Pilih Absen Masuk terlebih dahulu.';}
    if(mode==='in' && !match.shifts.length){allowed=false;hint='Jadwal pada tabel jam_masuk belum tersedia. Hubungi admin SIMRS.';}
    if(mode==='in' && !$('attendance-shift').value)allowed=false;
    $('attendance-shift').disabled=busy || mode==='out';
    $('attendance-state').textContent=busy?'Sedang menyimpan presensi...':hint; $('attendance-save').disabled=!allowed||busy;
    return allowed && !busy;
  }
  async function submitAttendance() {
    if(admin || busy || attendanceHalted || !match || !updateAttendance())return;
    const submittedMode=mode, captured=match;
    const chosen=captured.shifts.find(s=>s.shift===$('attendance-shift').value);
    busy=true;updateAttendance();status('Sedang menyimpan absen '+(submittedMode==='in'?'masuk':'pulang')+'...');
    try{
      const result=await api('attend',{mode:submittedMode,shift:chosen?.shift||'',jam_masuk:chosen?.jam_masuk||'',token:captured.token,descriptor:captured.descriptor,image:captured.image});
      completedFace=captured.descriptor;emptyFrames=0;
      clearIdentity();showAttendanceToast(result,submittedMode);nextMatch=Date.now()+5000;
      status('Presensi berhasil disimpan. Silakan bergantian dengan pegawai berikutnya.');
    }catch(e){
      attendanceHalted=true;clearIdentity();message(e.message,true);
      status('Presensi belum dapat dipastikan. Periksa daftar presensi, lalu tekan Pindai ulang untuk mencoba kembali.');
    }finally{busy=false;}
  }
  function updateEnroll() {
    if(!admin)return;
    const registered=!!employees.find(p=>String(p.id)===selected)?.updated_at;
    $('sample-progress').textContent=registered?'Wajah sudah terdaftar. Hapus data wajah sebelumnya untuk mendaftar ulang.':`${samples.length} dari 3 sampel diambil`;
    $('enroll-save').disabled=registered||!selected||samples.length!==3||!$('face-consent').checked||!$('face-card-number').value.trim()||busy;
    $('reset-samples').disabled=registered||busy;
    $('face-consent').disabled=registered||busy;
    $('face-card-number').readOnly=registered;
  }
  async function loadEmployees() {
    const result=await api('employees'); employees=result.employees; filterEmployees();
    $('directory-summary').textContent=`${employees.length} pegawai SIMRS · ${employees.filter(p=>p.updated_at).length} sudah mendaftarkan wajah`;
  }
  function chooseEmployee(id) {
    selected=String(id); resetEnrollmentSamples(); $('face-consent').checked=false;
    $('employee-select').value=selected;
    const p=employees.find(p=>String(p.id)===selected);
    $('face-name').value=p?.nama||''; $('face-card-number').value=p?.kartu||'';
    $('employee-department').textContent=p ? `${p.nama_departemen||p.departemen} · ${p.stts_aktif}` : '';
    $('enroll-remove').hidden=!p?.updated_at; updateEnroll();
  }
  function filterEmployees() {
    const search=$('employee-search').value.trim().toLocaleLowerCase();
    const list=employees.filter(p=>`${p.nama} ${p.nik} ${p.kartu||''}`.toLocaleLowerCase().includes(search));
    $('employee-select').replaceChildren(new Option('Pilih pegawai',''));
    employees.filter(p=>p.stts_aktif==='AKTIF' && (list.includes(p)||String(p.id)===selected)).forEach(p=>$('employee-select').add(new Option(`${p.nama} · ${p.nik}`,p.id)));
    $('employee-select').value=selected;
    $('employee-table').replaceChildren();
    list.forEach(p=>{
      const tr=document.createElement('tr');
      [`${p.nama} / ${p.nik}`,p.nama_departemen||p.departemen,p.kartu||'Belum diisi'].forEach(text=>{const td=document.createElement('td');td.textContent=text;tr.append(td);});
      const td=document.createElement('td'), badge=document.createElement('span');badge.className=`status-pill ${p.updated_at?'':'pending'}`;badge.textContent=p.updated_at?'Terdaftar':'Belum terdaftar';td.append(badge);tr.append(td);
      const action=document.createElement('td'), button=document.createElement('button');button.type='button';button.className='face-button secondary';button.textContent=p.stts_aktif==='AKTIF'?'Kelola wajah':p.stts_aktif;button.disabled=p.stts_aktif!=='AKTIF';button.onclick=()=>{chooseEmployee(p.id);$('face-workspace').scrollIntoView({behavior:'smooth'});};action.append(button);tr.append(action);$('employee-table').append(tr);
    });
  }
  async function startCamera() {
    if(running || starting)return;
    if(document.hidden){resumeCamera=true;return;}
    starting=true;
    const generation=++cameraGeneration;
    $('camera-start').disabled=true; message('');
    try {
      if(!window.isSecureContext||!navigator.mediaDevices?.getUserMedia) throw new Error('Kamera memerlukan localhost atau alamat HTTPS.');
      if(!window.faceapi)throw new Error('Pustaka pengenalan wajah belum tersedia. Muat ulang atau periksa berkas model di server.');
      status('Menunggu izin kamera dari browser…');
      const requestedStream=await navigator.mediaDevices.getUserMedia({video:{width:{ideal:960},height:{ideal:720},facingMode:'user'},audio:false});
      if(generation!==cameraGeneration){requestedStream.getTracks().forEach(t=>t.stop());return;}
      stream=requestedStream;
      status('Memuat model pengenalan wajah lokal…');
      if(!loaded){await Promise.all([faceapi.nets.tinyFaceDetector.loadFromUri('models'),faceapi.nets.faceLandmark68Net.loadFromUri('models'),faceapi.nets.faceRecognitionNet.loadFromUri('models')]);loaded=true;}
      if(generation!==cameraGeneration)return;
      video.srcObject=stream; await video.play(); if(generation!==cameraGeneration)return; running=true; $('camera-placeholder').hidden=true; $('camera-start').hidden=true; $('camera-stop').hidden=false; $('camera-badge').textContent='Kamera aktif';
      stream.getVideoTracks()[0].addEventListener('ended',()=>{stopCamera();message('Kamera terputus. Aktifkan kembali kamera.',true);});
      nextMatch=0; loop(generation);
    }catch(error){stopCamera();message(error.name==='NotAllowedError'?'Izin kamera ditolak. Izinkan akses kamera melalui pengaturan browser.':error.name==='NotFoundError'?'Kamera tidak ditemukan. Hubungkan kamera dan coba lagi.':error.message,true);status('Kamera belum siap.');}
    finally{starting=false;$('camera-start').disabled=false;if(resumeCamera && !document.hidden){resumeCamera=false;startCamera();}}
  }
  function stopCamera() {
    resetSampleHold();enrollmentRevision++;
    running=false;cameraGeneration++;clearTimeout(timer);stream?.getTracks().forEach(t=>t.stop());stream=null;video.srcObject=null;lastFace=null;lastSeen=0;stable=0;previous=null;clearIdentity();
    $('camera-start').hidden=false;$('camera-stop').hidden=true;$('camera-placeholder').hidden=false;$('camera-badge').textContent='Belum aktif';status('Kamera dimatikan.');updateEnroll();
  }
  async function loop(generation) {
    if(!running || generation!==cameraGeneration)return;
    try {
      if(busy)return;
      if(!admin && attendanceHalted)return;
      if(!admin && match){updateAttendance();return;}
      const frame=captureFrame();
      const scanRevision=enrollmentRevision;
      const faces=await faceapi.detectAllFaces(frame,new faceapi.TinyFaceDetectorOptions({inputSize:416,scoreThreshold:0.7})).withFaceLandmarks().withFaceDescriptors();
      if(!running || generation!==cameraGeneration)return;
      if(admin && (scanRevision!==enrollmentRevision || busy))return;
      if(!admin && completedFace){
        if(faces.length===0){emptyFrames++;if(emptyFrames>=3){completedFace=null;emptyFrames=0;}}
        else {emptyFrames=0;if(faces.length===1 && distance(completedFace,Array.from(faces[0].descriptor))>.5)completedFace=null;}
        if(completedFace){status('Presensi berhasil disimpan. Silakan bergantian dengan pegawai berikutnya.');return;}
      }
      if(faces.length!==1 || faces[0].detection.box.width<100 || faces[0].detection.box.height<100){
        if(!admin && liveChallenge && faces.length===0 && Date.now()-lastSeen<1500){
          status('Wajah sesaat tidak terlihat. Hadap kamera kembali untuk melanjutkan.');return;
        }
        resetSampleHold();lastFace=null;stable=0;previous=null;clearIdentity();status(faces.length>1?'Lebih dari satu wajah terlihat. Satu pegawai saja di depan kamera.':faces.length===1?'Dekatkan wajah ke kamera.':'Posisikan wajah di dalam area kamera.');return;
      }
      const descriptor=Array.from(faces[0].descriptor);
      stable=previous&&distance(previous,descriptor)<0.35?stable+1:1;previous=descriptor;lastFace=descriptor;lastSeen=Date.now();
      if(admin){autoCaptureSample(faces[0]);return;}
      if(Date.now()<nextMatch)return;
      if(!liveChallenge){
        if(stable<2){status('Hadap kamera dan tahan posisi untuk pemeriksaan gerakan.');return;}
        const challenge=await api('live-start',{descriptor});
        if(!running || generation!==cameraGeneration)return;
        liveChallenge=challenge.challenge;status(challenge.instruction);
        $('camera-badge').textContent='Ikuti instruksi';return;
      }
      {
        const points=faces[0].landmarks.positions.map(p=>[p.x/frame.width,p.y/frame.height]);
        const progress=await api('live-step',{challenge:liveChallenge,points,descriptor});
        if(!running || generation!==cameraGeneration)return;
        status(progress.instruction);
        if(!progress.done)return;
        liveChallenge=null;nextMatch=Date.now()+3000;
        const result=await api('recognize',{descriptor,liveness_ticket:progress.ticket});
        if(!running || generation!==cameraGeneration)return;
        if(result.matched){
          match={...result,descriptor,image:frame.toDataURL('image/jpeg',0.85)};
          expires=Date.now()+result.expires_in*1000;
          $('face-capture').src=match.image; $('face-capture').hidden=false;
          $('camera-badge').textContent='Foto tersimpan sementara';
          status('Wajah dikenali. Presensi otomatis disimpan jika jadwal tersedia.');
          renderMatch();
          await submitAttendance();
        }
        else status(result.message);
      }
    }catch(error){resetSampleHold();lastFace=null;stable=0;previous=null;clearIdentity();status(error.message+' Mencoba kembali sebentar lagi.');nextMatch=Date.now()+3000;}
    finally{updateEnroll();if(running && generation===cameraGeneration)timer=setTimeout(()=>loop(generation),liveChallenge?100:350);}
  }
  function captureFrame(){const canvas=document.createElement('canvas');canvas.width=640;canvas.height=480;canvas.getContext('2d').drawImage(video,0,0,640,480);return canvas;}
  $('camera-start').onclick=startCamera; $('camera-stop').onclick=stopCamera;
  if(admin){
    $('login-form').onsubmit=async event=>{event.preventDefault();const button=event.submitter;button.disabled=true;try{await api('login',{username:$('admin-user').value,password:$('admin-pass').value});$('admin-pass').value='';setAdmin(true);await loadEmployees();await startCamera();if(running)message('Anda masuk sebagai admin. Pilih pegawai untuk mendaftarkan wajah.');}catch(e){message(e.message,true);}finally{button.disabled=false;}};
    $('admin-logout').onclick=async()=>{try{await api('logout',{});setAdmin(false);message('Sesi admin telah berakhir.');}catch(e){message(e.message,true);}};
    $('employee-search').oninput=filterEmployees; $('employee-select').onchange=()=>chooseEmployee($('employee-select').value);
    $('reset-samples').onclick=()=>{resetEnrollmentSamples();updateEnroll();message('');status('Sampel diulang. Hadap kamera untuk pengambilan otomatis.');};
    $('face-consent').onchange=updateEnroll;$('face-card-number').oninput=updateEnroll;
    $('enroll-save').onclick=async()=>{busy=true;updateEnroll();try{const result=await api('enroll',{employee_id:selected,card:$('face-card-number').value.trim(),samples,consent:$('face-consent').checked});message(result.message);await loadEmployees();chooseEmployee(selected);}catch(e){message(e.message,true);}finally{busy=false;updateEnroll();}};
    $('enroll-remove').onclick=async()=>{if(!confirm('Hapus data wajah pegawai ini? Data pegawai dan riwayat presensi tetap tersimpan.'))return;try{await api('remove',{employee_id:selected});await loadEmployees();chooseEmployee(selected);message('Data wajah berhasil dihapus.');}catch(e){message(e.message,true);}};
  }else{
    $('attendance-toast-close').onclick=closeAttendanceToast;
    document.addEventListener('keydown',event=>{if(event.key==='Escape' && !$('attendance-toast').hidden)closeAttendanceToast();});
    document.querySelectorAll('[data-attendance]').forEach(button=>button.onclick=()=>{if(busy || mode===button.dataset.attendance)return;mode=button.dataset.attendance;clearIdentity();document.querySelectorAll('[data-attendance]').forEach(b=>{const active=b===button;b.classList.toggle('selected',active);b.setAttribute('aria-pressed',String(active));});renderMatch();});
    $('attendance-shift').onchange=()=>{if(busy)return;if(match && mode==='in')match.selectedShift=$('attendance-shift').value;updateAttendance();submitAttendance();};
    $('scan-reset').onclick=()=>{if(busy)return;attendanceHalted=false;completedFace=null;emptyFrames=0;clearIdentity();nextMatch=0;message('');};
    $('attendance-save').onclick=submitAttendance;
  }
  window.addEventListener('pagehide',stopCamera);
  document.addEventListener('visibilitychange',()=>{if(document.hidden && (running || starting)){resumeCamera=true;stopCamera();}else if(!document.hidden && resumeCamera && !starting){resumeCamera=false;startCamera();}});
  const tick=()=>{$('face-clock').textContent=new Intl.DateTimeFormat('id-ID',{dateStyle:'full',timeStyle:'medium',timeZone:'Asia/Jakarta'}).format(new Date())+' WIB';if(!admin&&match&&Date.now()>expires)clearIdentity();};tick();setInterval(tick,1000);
  api('bootstrap').then(async data=>{csrf=data.csrf;if(admin){setAdmin(data.admin);if(data.admin){await loadEmployees();await startCamera();}}else{await startCamera();if(!data.profiles && running)message('Belum ada wajah terdaftar. Admin perlu mendaftarkan wajah melalui menu Data Pegawai.');}}).catch(e=>message(e.message,true));
})();
