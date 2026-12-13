<?php

namespace App\Exceptions;

use Exception;

/** Kesalahan isi berkas backup yang diunggah saat restore (HTTP 400). */
class InvalidBackupException extends Exception
{
}
