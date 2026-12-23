/* Dijalankan sebelum halaman digambar, supaya animasi pembuka tidak terulang tiap pindah halaman. */
(function () {
  const root = document.documentElement.classList;
  // Perangkat Apple memakai SF Pro bawaannya, yang jarak hurufnya sudah diatur sistem.
  if (/Mac|iPhone|iPad|iPod/.test(navigator.platform)) root.add('apel');
  try {
    if (sessionStorage.getItem('kenal')) root.add('kenal');
    sessionStorage.setItem('kenal', '1');
    // Setelah menyimpan isian, halaman dimuat ulang tanpa animasi dan tetap di posisi gulir yang sama.
    if (sessionStorage.getItem('gulir') !== null) root.add('diam');
  } catch { /* penyimpanan diblokir: animasi pembuka tampil lagi, tidak apa-apa */ }
})();
