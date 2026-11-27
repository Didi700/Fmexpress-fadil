<?php

namespace App\Exceptions;

use RuntimeException;

/** Action refusée par une règle métier (rendue en 403 avec le message). */
class ActionInterditeException extends RuntimeException {}
