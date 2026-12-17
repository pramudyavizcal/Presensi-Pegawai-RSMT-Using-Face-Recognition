<?php
// Keep private attendance photos behind the API's existing admin session.
function presensi_photo_view($source) {
    $source=(string)$source;
    if($source==='' || $source==='pages/pegawai/')return '<span>Foto belum tersedia</span>';
    $private=strpos($source,'api-face.php?action=photo')===0;
    $login='<a href="index.php?page=Pegawai">Masuk admin untuk melihat foto</a>';
    if($private && (empty($_SESSION['face_admin_until']) || $_SESSION['face_admin_until']<time()))return $login;
    $url=htmlspecialchars($source,ENT_QUOTES,'UTF-8');
    $fallback=$private?'Foto tidak tersedia atau sesi admin berakhir. '.$login:'Foto tidak tersedia.';
    return '<span class="presensi-photo"><img src="'.$url.'" width="120" height="120" alt="Foto presensi pegawai" loading="lazy" style="object-fit:cover;border-radius:10px" onerror="this.hidden=true;this.nextElementSibling.hidden=false"><span hidden>'.$fallback.'</span></span>';
}
