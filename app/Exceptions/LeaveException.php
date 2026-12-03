<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Perubahan status pengajuan ditolak karena keadaannya sudah berubah (mis. sudah diproses).
 */
class LeaveException extends RuntimeException
{
}
