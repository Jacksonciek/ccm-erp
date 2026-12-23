<?php

namespace App\Support;

/** Ditolak aturan pembukuan. Pesannya aman dan memang ditujukan untuk pengguna. */
class RuleViolation extends \RuntimeException {}
