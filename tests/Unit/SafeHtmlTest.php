<?php

namespace Tests\Unit;

use App\Support\SafeHtml;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SafeHtmlTest extends TestCase
{
    public static function cases(): array
    {
        return [
            'editor formatting is kept' => ['<div><strong>Bold</strong> and <em>italic</em><br>next</div>', '<div><strong>Bold</strong> and <em>italic</em><br>next</div>'],
            'lists and headings are kept' => ['<h1>Title</h1><ul><li>One</li></ul><blockquote>Quote</blockquote>', '<h1>Title</h1><ul><li>One</li></ul><blockquote>Quote</blockquote>'],
            'scripts are dropped with their code' => ['<p>ok</p><script>alert(1)</script>', '<p>ok</p>'],
            'event handlers and styles are removed' => ['<p onclick="steal()" style="color:red" class="x">text</p>', '<p>text</p>'],
            'safe links keep their target' => ['<a href="https://ridex.test/help" target="_blank">Help</a>', '<a href="https://ridex.test/help" rel="noopener noreferrer nofollow">Help</a>'],
            'script links lose their target' => ['<a href="javascript:alert(1)">x</a>', '<a>x</a>'],
            'disguised script links lose their target' => ['<a href=" JaVaScRiPt:alert(1)">x</a>', '<a>x</a>'],
            'unknown tags are unwrapped' => ['<span class="big">Hi <b>there</b></span>', 'Hi <b>there</b>'],
            'images and frames vanish' => ['<p>A<img src="x" onerror="alert(1)"></p><iframe src="https://evil.test"></iframe>', '<p>A</p>'],
            'comments are removed' => ['<p>a<!-- secret --></p>', '<p>a</p>'],
            'an empty editor is blank' => ['<div><br></div>', ''],
            'unicode text survives' => ['<p>مرحبا — ok</p>', '<p>مرحبا — ok</p>'],
            'escaped text stays text' => ['<p>&lt;script&gt; is shown</p>', '<p>&lt;script&gt; is shown</p>'],
        ];
    }

    #[DataProvider('cases')]
    public function test_clean(string $html, string $expected): void
    {
        $this->assertSame($expected, SafeHtml::clean($html));
    }

    public function test_blank_input_is_blank(): void
    {
        $this->assertSame('', SafeHtml::clean(null));
        $this->assertSame('', SafeHtml::clean('   '));
    }
}
