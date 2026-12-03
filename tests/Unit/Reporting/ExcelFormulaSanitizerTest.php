<?php

namespace Tests\Unit\Reporting;

use App\Domain\Reporting\Support\ExcelFormulaSanitizer;
use PHPUnit\Framework\TestCase;

class ExcelFormulaSanitizerTest extends TestCase
{
    public function test_prefixes_dangerous_formula_characters_with_single_quote(): void
    {
        $this->assertSame("'=SUM(A1:A5)", ExcelFormulaSanitizer::sanitize('=SUM(A1:A5)'));
        $this->assertSame("'+CMD|' /C calc'!A0", ExcelFormulaSanitizer::sanitize("+CMD|' /C calc'!A0"));
        $this->assertSame("'-2+3+cmd", ExcelFormulaSanitizer::sanitize('-2+3+cmd'));
        $this->assertSame("'@SUM(1+1)*cmd", ExcelFormulaSanitizer::sanitize('@SUM(1+1)*cmd'));
        $this->assertSame("' =1+1", ExcelFormulaSanitizer::sanitize(' =1+1'));
        $this->assertSame("'\t=1+1", ExcelFormulaSanitizer::sanitize("\t=1+1"));
    }

    public function test_leaves_safe_strings_and_non_strings_untouched(): void
    {
        $this->assertSame('Budi Santoso', ExcelFormulaSanitizer::sanitize('Budi Santoso'));
        $this->assertSame('EMP-001', ExcelFormulaSanitizer::sanitize('EMP-001'));
        $this->assertSame('', ExcelFormulaSanitizer::sanitize(''));
        $this->assertSame(85.5, ExcelFormulaSanitizer::sanitize(85.5));
        $this->assertSame(10, ExcelFormulaSanitizer::sanitize(10));
        $this->assertNull(ExcelFormulaSanitizer::sanitize(null));
    }

    public function test_sanitize_row_handles_mixed_values(): void
    {
        $row = ExcelFormulaSanitizer::sanitizeRow([
            1,
            '=cmd',
            'Siti Rahma',
            '@evil',
            92.4,
        ]);

        $this->assertSame([1, "'=cmd", 'Siti Rahma', "'@evil", 92.4], $row);
    }
}
