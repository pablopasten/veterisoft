<?php
namespace App\Models;
class LabExam extends TenantModel
{
    protected function casts(): array { return ['published_at'=>'datetime']; }
}
