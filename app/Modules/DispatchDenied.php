<?php
declare(strict_types=1);
namespace KodPazar\Modules;

/** An authorization failure before loading or calling any adapter. */
final class DispatchDenied extends \RuntimeException {}
