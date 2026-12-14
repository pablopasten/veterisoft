<?php
namespace App\Models;
class Document extends TenantModel
{
    protected function casts(): array { return ['published_at'=>'datetime']; }
}
