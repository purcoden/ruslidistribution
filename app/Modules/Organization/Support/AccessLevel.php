<?php

namespace App\Modules\Organization\Support;

enum AccessLevel
{
    /** Seluruh data perusahaan, semua cabang. */
    case All;
    /** Melihat seluruh perusahaan, mengubah data cabangnya sendiri. */
    case Branch;
    /** Hanya data milik sendiri. */
    case Own;
}
