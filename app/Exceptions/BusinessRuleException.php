<?php

namespace App\Exceptions;

use RuntimeException;

/** Error de regla de negocio (stock insuficiente, pago mayor al saldo, etc.). */
class BusinessRuleException extends RuntimeException {}
