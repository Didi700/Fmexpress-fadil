<?php

namespace App\Exceptions;

use RuntimeException;

/** Opération refusée par une règle métier d'état (rendue en 422 avec le message). */
class OperationImpossibleException extends RuntimeException {}
