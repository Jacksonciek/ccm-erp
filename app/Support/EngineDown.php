<?php

namespace App\Support;

/** Mesin Rust tidak bisa dijalankan. Tidak ada transaksi yang boleh tersimpan dalam keadaan ini. */
class EngineDown extends \RuntimeException {}
