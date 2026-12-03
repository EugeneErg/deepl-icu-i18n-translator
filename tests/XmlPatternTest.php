<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\DeepLIcuI18nTranslator\XmlPattern;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class XmlPatternTest extends TestCase
{
    #[Test]
    public function variablesBecomeTagsAndTextIsEscaped(): void
    {
        $this->assertSame(
            'Tom &amp; <x id="0"/> say "1 &lt; 2"',
            XmlPattern::encode(['Tom & ', new Variable(0), ' say "1 < 2"']),
        );
    }

    #[Test]
    public function aTranslationComesBackAsAPattern(): void
    {
        $this->assertEquals(
            ['Том &amp; ', new Variable(0), ' "1 < 2"'],
            XmlPattern::decode('Том &amp;amp; <x id="0"/> &quot;1 &lt; 2&quot;', ['Tom & ', new Variable(0), ' "1 < 2"']),
        );
    }

    #[Test]
    public function tagsWrittenOutOrQuotedOtherwiseAreRead(): void
    {
        $this->assertEquals(
            [new Variable(1), ' и ', new Variable(0)],
            XmlPattern::decode("<x id='1'></x> и <x  id=\"0\" />", [new Variable(0), ' and ', new Variable(1)]),
        );
    }

    #[Test]
    public function theSpacesAroundTheSourceAreKept(): void
    {
        $this->assertEquals(['  Привет '], XmlPattern::decode('Привет', ['  Hello ']));
        $this->assertEquals([' ', new Variable(0), " мир\n"], XmlPattern::decode(' <x id="0"/> мир ', [' ', new Variable(0), " world\n"]));
        $this->assertEquals(['мир'], XmlPattern::decode(' мир ', [new Variable(0), 'world']));
        $this->assertEquals([' ', new Variable(0), ' '], XmlPattern::decode('<x id="0"/>', [' ', new Variable(0), ' ']));
        $this->assertEquals(['  '], XmlPattern::decode('', ['  ']));
        $this->assertSame([], XmlPattern::decode('', ['x']));
    }

    #[Test]
    public function aTextWithoutLettersNeedsNoTranslation(): void
    {
        $this->assertFalse(XmlPattern::hasWords([new Variable(0), ' – 42 %']));
        $this->assertTrue(XmlPattern::hasWords([new Variable(0), ' ok']));
        $this->assertTrue(XmlPattern::hasWords(['день']));
    }
}
