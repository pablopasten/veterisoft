<?php
namespace Tests\Unit;
use App\Support\Rut;
use PHPUnit\Framework\TestCase;
class RutTest extends TestCase
{
    public function test_normalizes_and_verifies_check_digit(): void {
        $this->assertSame('12345678-5',Rut::normalize('12.345.678-5'));
    }
    public function test_invalid_rut_is_rejected(): void {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        Rut::normalize('12345678-9');
    }
}
