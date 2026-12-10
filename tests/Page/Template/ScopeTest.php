<?php

declare(strict_types=1);

namespace MiniPaviService\Tests\Page\Template;

use MiniPaviService\InvalidValueException;
use MiniPaviService\Page\Building\AttributeValues;
use MiniPaviService\Page\Template\Scope;
use MiniPaviService\Tests\Support\Page\PrivateProperties;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Scope::class)]
final class ScopeTest extends TestCase
{
    public function testSubstitutesPlaceholdersFollowingDots(): void
    {
        $scope = new Scope([
            'name' => 'Acme',
            'game' => ['title' => 'Chess', 'studio' => (object) ['city' => 'Paris']],
            'items' => new \ArrayObject(['first' => 'one']),
            'count' => 3,
        ]);

        self::assertSame(
            'Acme: Chess (Paris), 3 games, one',
            $scope->substitute('{{name}}: {{ game.title }} ({{game.studio.city}}), {{count}} games, {{items.first}}'),
        );
    }

    public function testBooleansAndNullBecomeText(): void
    {
        $scope = new Scope(['yes' => true, 'no' => false, 'none' => null]);

        self::assertSame('[1][][]', $scope->substitute('[{{yes}}][{{no}}][{{none}}]'));
    }

    public function testLeavesTextWithoutPlaceholdersAsItIs(): void
    {
        self::assertSame('{single} {{ }} {{1abc}}', (new Scope())->substitute('{single} {{ }} {{1abc}}'));
    }

    public function testUnknownVariableThrows(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('unknown variable {{game.year}}: no "year" in array');

        (new Scope(['game' => ['title' => 'Chess']]))->substitute('{{game.year}}');
    }

    public function testValueThatIsNotTextThrows(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('{{game}} is not text (array)');

        (new Scope(['game' => []]))->substitute('{{game}}');
    }

    public function testReadsPropertiesOfObjects(): void
    {
        $game = new class {
            public ?string $year = null;

            public string $title = 'Chess';

            public function __isset(string $name): bool
            {
                return $name === 'studio';
            }

            public function __get(string $name): string
            {
                return 'Acme';
            }
        };
        $scope = new Scope(['game' => $game]);

        // Declared (even null), or given by __isset() and __get()
        self::assertSame(['Chess', null, 'Acme'], [
            $scope->value('game.title'),
            $scope->value('game.year'),
            $scope->value('game.studio'),
        ]);
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('no "city" in class@anonymous');
        $scope->value('game.city');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonPublicProperties(): iterable
    {
        yield 'a private property' => ['city'];
        yield 'a protected property' => ['nickname'];
    }

    #[DataProvider('nonPublicProperties')]
    public function testDoesntReadPropertiesThatArentPublic(string $name): void
    {
        $scope = new Scope(['user' => new PrivateProperties()]);
        self::assertSame('Léa', $scope->value('user.name'));

        // Unknown, as from outside the object: not an \Error reading it
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage(
            "unknown variable {{user.{$name}}}: no \"{$name}\" in " . PrivateProperties::class,
        );
        $scope->value("user.{$name}");
    }

    public function testReadsAPrivatePropertyItGivesThroughGet(): void
    {
        $user = new class {
            private string $city = 'Lyon';

            public function __isset(string $name): bool
            {
                return $name === 'city';
            }

            public function __get(string $name): string
            {
                return "in {$this->city}";
            }
        };

        self::assertSame('in Lyon', (new Scope(['user' => $user]))->value('user.city'));
    }

    public function testWithAddsVariablesAndChangesTheRowOffset(): void
    {
        $scope = (new Scope(['a' => 1, 'b' => 2]))->with(['b' => 3], rowOffset: 5);

        self::assertSame([1, 3], [$scope->value('a'), $scope->value('b')]);
        // Rows relative to row 5
        self::assertSame(6, $scope->rows()->rowOf(1));
        // Replaced, not added to: a nested <foreach> gives its item's row of the page
        self::assertSame(8, $scope->with([], rowOffset: 8)->rows()->rowOf(0));
    }

    public function testElementsAreOnThePageOutsideOfALoopAndInTheItemInside(): void
    {
        $attributes = new AttributeValues(['row' => '1', 'col' => '3']);

        self::assertSame(
            $attributes,
            (new Scope())
                ->placement()
                ->placeByRow($attributes),
        );
        self::assertSame(
            1,
            (new Scope())
                ->rows()
                ->rowOf(1),
        );
        $inLoop = (new Scope())->with([], rowOffset: 5);
        self::assertSame(6, $inLoop->placement()->placeByRow($attributes)->int('row', default: 0));
    }

    /**
     * A generator can be read only once: its items are read the first time, for the scope and
     * those it gives
     */
    public function testValueGivesTheItemsOfATraversableReadOnceForEveryScope(): void
    {
        $games = (static function (): \Generator {
            yield 'pirates' => 'Harbour Pirates';
            yield 'rocket' => 'Rocket Rescue';
        })();
        $scope = new Scope(['games' => $games, 'user' => (object) ['games' => $games]]);

        self::assertSame(['Harbour Pirates', 'Rocket Rescue'], $scope->value('games'));
        self::assertSame(['Harbour Pirates', 'Rocket Rescue'], $scope->value('user.games'));
        self::assertSame(['Harbour Pirates', 'Rocket Rescue'], $scope->with([], rowOffset: 2)->value('games'));
    }
}
