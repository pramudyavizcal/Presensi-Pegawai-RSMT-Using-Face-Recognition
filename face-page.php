<?php if (!isset($halaman)) { http_response_code(404); exit; } $manage = $halaman === 'Pegawai'; ?>
<div id="face-app" data-mode="<?= $manage ? 'admin' : 'attendance' ?>">
  <?php if (!$manage): ?>
  <aside id="attendance-toast" class="attendance-toast" hidden aria-label="Notifikasi presensi">
    <div class="attendance-toast-icon" aria-hidden="true"><svg viewBox="0 0 52 52" fill="none"><circle cx="26" cy="26" r="23"/><path d="m15 26 8 8 15-16"/></svg></div>
    <div class="attendance-toast-content" role="status" aria-live="polite" aria-atomic="true"><strong id="attendance-toast-title"></strong><p id="attendance-toast-message"></p><span id="attendance-toast-status"></span></div>
    <button id="attendance-toast-close" type="button" aria-label="Tutup notifikasi presensi">&times;</button>
    <div class="attendance-toast-progress" aria-hidden="true"></div>
  </aside>
  <?php endif; ?>
  <div class="page-heading"><div><span class="eyebrow">PRESENSI WAJAH</span><h1><?= $manage ? 'Data pegawai & wajah' : 'Selamat datang' ?></h1><p><?= $manage ? 'Daftarkan wajah pegawai untuk memudahkan pencatatan kehadiran.' : 'Pilih absen masuk atau pulang, lalu ikuti instruksi kamera. Presensi tersimpan otomatis.' ?></p></div><div class="date-badge" id="face-clock"></div></div>
  <div id="face-message" role="status" aria-live="polite" hidden></div>
  <?php if ($manage): ?>
  <section class="face-card login-card" id="admin-login" hidden><h2>Masuk sebagai admin</h2><p>Gunakan akun administrator SIMRS untuk mendaftarkan atau mengganti wajah pegawai.</p><form id="login-form"><label for="admin-user">Username admin</label><input id="admin-user" autocomplete="username" required maxlength="100"><label for="admin-pass">Password</label><input id="admin-pass" type="password" autocomplete="current-password" required maxlength="100"><button class="face-button" type="submit">Masuk admin</button></form></section>
  <div id="admin-tools" hidden><div class="admin-toolbar"><button class="face-button secondary" id="admin-logout">Keluar admin</button></div></div>
  <?php else: ?>
  <div class="face-modes" role="group" aria-label="Jenis presensi"><button class="mode-button selected" data-attendance="in" aria-pressed="true"><span class="mode-icon">&#8600;</span><span><strong>Absen masuk</strong><small>Mulai jadwal kerja Anda</small></span></button><button class="mode-button" data-attendance="out" aria-pressed="false"><span class="mode-icon">&#8599;</span><span><strong>Absen pulang</strong><small>Selesaikan jadwal kerja Anda</small></span></button></div>
  <?php endif; ?>
  <div class="face-layout" id="face-workspace" <?= $manage ? 'hidden' : '' ?>>
    <section class="face-card camera-card"><div class="face-panel-title"><div><h2><?= $manage ? 'Pemindaian wajah pegawai' : 'Pengenalan wajah' ?></h2></div><span id="camera-badge">Belum aktif</span></div><div class="face-camera"><video id="face-video" autoplay muted playsinline></video><img id="face-capture" alt="Foto presensi yang diambil otomatis" hidden><div class="face-guide" aria-hidden="true"></div><div class="camera-placeholder" id="camera-placeholder">Menyiapkan kamera otomatis...</div><p id="scan-status" role="status" aria-live="polite" aria-atomic="true">Izinkan akses kamera jika browser meminta izin.</p></div><button class="face-button secondary" id="camera-start" type="button" hidden>Coba aktifkan kembali</button><button class="face-button secondary" id="camera-stop" type="button" hidden>Matikan kamera</button></section>
    <section class="face-card details-card"><h2><?= $manage ? 'Pendaftaran wajah' : 'Identitas pegawai' ?></h2>
      <?php if ($manage): ?>
      <label for="employee-search">Cari pegawai SIMRS</label><input id="employee-search" type="search" placeholder="Cari nama, NIK atau nomor kartu"><label for="employee-select">Pegawai</label><select id="employee-select"><option value="">Pilih pegawai</option></select>
      <?php else: ?><p>Nama dan nomor kartu terisi setelah wajah dikenali.</p><?php endif; ?>
      <label for="face-name">Nama</label><input id="face-name" readonly placeholder="<?= $manage ? 'Pilih pegawai terlebih dahulu' : 'Menunggu pengenalan wajah' ?>">
      <label for="face-card-number">Nomor kartu</label><input id="face-card-number" <?= $manage ? 'maxlength="25"' : 'readonly' ?> placeholder="<?= $manage ? 'Nomor kartu pegawai' : 'Terisi otomatis' ?>">
      <p id="employee-department" class="muted"></p>
      <?php if ($manage): ?>
      <div class="sample-progress" id="sample-progress">0 dari 3 sampel diambil</div><p>Tiga sampel diambil otomatis. Ikuti instruksi pada kamera, lalu simpan setelah sampel lengkap.</p><button class="face-button secondary" id="reset-samples">Ulangi sampel</button>
      <label class="consent-label"><input id="face-consent" type="checkbox">Pegawai menyetujui penyimpanan data wajah untuk keperluan presensi.</label>
      <button class="face-button" id="enroll-save" disabled>Simpan pendaftaran wajah</button><button class="face-button danger" id="enroll-remove" hidden>Hapus data wajah</button>
      <p class="muted">Pegawai baru perlu ditambahkan di master pegawai SIMRS terlebih dahulu.</p>
      <?php else: ?>
      <label id="attendance-shift-label" for="attendance-shift">Jam masuk</label><select id="attendance-shift" disabled><option value="">Kenali wajah terlebih dahulu</option></select><div class="attendance-help" id="attendance-state">Belum ada wajah yang dikenali.</div><button class="face-button" id="attendance-save" hidden disabled>Konfirmasi absen masuk</button><button class="face-button secondary" id="scan-reset">Pindai ulang</button>
      <?php endif; ?>
    </section>
  </div>
  <?php if ($manage): ?><section class="face-card employee-directory" id="employee-directory" hidden><h2>Pegawai & status pendaftaran</h2><p id="directory-summary"></p><div class="table-scroll"><table><thead><tr><th>Nama / NIK</th><th>Departemen</th><th>Nomor kartu</th><th>Status wajah</th><th></th></tr></thead><tbody id="employee-table"></tbody></table></div></section><?php endif; ?>
</div>
<script src="vendor/face-api/face-api.min.js" defer></script>
<script src="js/face-presensi.js" defer></script>
