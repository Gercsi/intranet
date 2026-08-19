<?php
declare(strict_types=1);
namespace Intranet\Modules\Event\Exceptions;
use RuntimeException;
final class EventValidationException extends RuntimeException { /** @param array<string,list<string>> $errors */ public function __construct(public readonly array $errors){parent::__construct('Event validation failed.');} }
