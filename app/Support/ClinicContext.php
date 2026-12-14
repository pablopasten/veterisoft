<?php
namespace App\Support;

use App\Models\Clinic;
use LogicException;

final class ClinicContext
{
    private ?Clinic $clinic = null;
    public function set(Clinic $clinic): void { $this->clinic = $clinic; }
    public function clear(): void { $this->clinic = null; }
    public function clinic(): Clinic { return $this->clinic ?? throw new LogicException('Falta contexto de clínica.'); }
    public function id(): int { return $this->clinic()->id; }
}
