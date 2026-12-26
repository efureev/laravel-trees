<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests\Functional;

use Fureev\Trees\Database\Migrate;
use Fureev\Trees\Healthy\HealthyChecker;
use Fureev\Trees\Tests\Functional\Documentation\Check;
use Fureev\Trees\Tests\Functional\Documentation\Example;
use Fureev\Trees\Tests\Functional\Documentation\Models;
use Fureev\Trees\Tests\Functional\Documentation\Outline;
use Fureev\Trees\Tests\Functional\Documentation\Section;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Runs the examples of the documentation the way a reader would, one after another under each heading,
 * and compares what comes of them with what the page says.
 *
 * - The drawing ahead of the code is the tree it starts from, or else the one at the top of the page.
 *   Its nodes are variables, just read: `$phones` for "Phones".
 * - A drawing after the code is the tree that has to be there by then, and `console` what is printed.
 * - `// => value` and `// throws Exception` are checked line by line.
 */
class DocumentedUseCasesTest extends AbstractFunctionalTestCase
{
    private const string DOCS = __DIR__ . '/../../docs';

    private const array MODELS = [
        'categories' => Models\Category::class,
        'menus'      => Models\Menu::class,
        'pages'      => Models\Page::class,
    ];

    /**
     * @return list<string>
     */
    private static function pages(): array
    {
        return array_merge(
            [self::DOCS . '/../Readme.md'],
            glob(self::DOCS . '/*.md') ?: [],
            glob(self::DOCS . '/*/*.md') ?: []
        );
    }

    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::MODELS as $name => $model) {
            Schema::create(
                $name,
                static function (Blueprint $table) use ($model) {
                    $table->id();
                    $table->string('title');
                    $table->string('slug')->nullable()->unique();
                    $table->string('access')->nullable();
                    $table->integer('views')->default(0);
                    $table->integer('version')->default(0);
                    $table->boolean('is_protected')->default(false);

                    Migrate::columnsFromModel($table, $model);

                    $table->timestamps();
                    $table->softDeletes();
                }
            );
        }

        Schema::create(
            'comments',
            static function (Blueprint $table) {
                $table->id();
                $table->text('body');

                Migrate::columnsFromModel($table, Models\Menu::class);

                $table->timestamps();
            }
        );

        Schema::create(
            'products',
            static function (Blueprint $table) {
                $table->id();
                $table->foreignId('category_id')->constrained();
                $table->string('title');
            }
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function exampleProvider(): iterable
    {
        foreach (self::pages() as $path) {
            foreach (Section::allOf($path) as $title => $section) {
                if ($section->isChecked()) {
                    yield basename($path, '.md') . ": $title" => [
                        $path,
                        $title,
                    ];
                }
            }
        }
    }

    #[Test]
    #[DataProvider('exampleProvider')]
    public function theExampleDoesWhatThePageSays(string $path, string $title): void
    {
        $section   = Section::allOf($path)[$title];
        $namespace = 'Documentation\\' . basename($path, '.md') . '\\S' . md5($title);
        $known     = "Fureev\\Trees\\Tests\\Functional\\Documentation\\Models\\$section->model";
        $table     = (string)array_search($known, self::MODELS, true);
        $model     = $known;
        $blocks    = $section->blocks;
        $defined   = [];

        // A page that shows a model of its own means that model by the rest of the example.
        while (Example::definedIn(($blocks[0][1] ?? '')) !== []) {
            $code = array_shift($blocks)[1];

            $this->perform(Example::compile($code, $namespace, $defined), []);

            $defined = array_merge($defined, Example::definedIn($code));

            if (in_array($section->model, $defined, true)) {
                $model = "$namespace\\$section->model";
            }
        }

        $output = new BufferedOutput();
        $known  = array_merge(
            Outline::plant($model, $section->before),
            [
                'check'  => new Check($table, $section->isStamped),
                'output' => $output,
            ]
        );

        foreach ($blocks as [$language, $content]) {
            match ($language) {
                'php'     => $known = $this->perform(Example::compile($content, $namespace, $defined), $known),
                'text'    => $this->assertDrawing($content, $model),
                'console' => static::assertSame($content, trim(str_replace("\r", '', $output->fetch()))),
            };

            $defined = array_merge($defined, $language === 'php' ? Example::definedIn($content) : []);
        }

        static::assertSame($section->isBroken, (new HealthyChecker($model))->isBroken(), 'The tree is not sound.');
    }

    /**
     * @param class-string<Model> $model
     */
    private function assertDrawing(string $expected, string $model): void
    {
        $actual = Outline::draw($model);

        static::assertSame(
            $expected,
            preg_match('/\(trashed \d/', $expected) === 1 ? $actual : Outline::withoutDates($actual)
        );
    }

    /**
     * @param array<string, mixed> $known the variables, those of the examples before included
     *
     * @return array<string, mixed>
     */
    private function perform(string $source, array $known): array
    {
        $path = tempnam(sys_get_temp_dir(), 'doc') . '.php';
        file_put_contents($path, $source);

        try {
            // An example may well have a variable called `$path`, which must not take the place of this one.
            return (static function (): array {
                extract(func_get_arg(1), EXTR_SKIP);

                return require func_get_arg(0);
            })($path, $known);
        } finally {
            unlink($path);
            DB::flushQueryLog();
        }
    }

    /**
     * Whoever looks a case up in the matrix finds it described, and finds nothing that is not there.
     */
    #[Test]
    public function everyCaseOfTheMatrixIsDescribed(): void
    {
        preg_match_all(
            '/^\| ([CMDRQTHSELK]\d\d) \|/m',
            (string)file_get_contents(self::DOCS . '/UseCaseMatrix.md'),
            $rows
        );

        $described = [];
        $unproven  = [];

        foreach (glob(self::DOCS . '/use-cases/*.md') ?: [] as $path) {
            foreach (Section::allOf($path) as $title => $section) {
                if (preg_match('/^([A-Z]\d\d)\. /', $title, $match) !== 1) {
                    continue;
                }

                $described[] = $match[1];

                if (!$section->isChecked() && !str_starts_with($title, 'K')) {
                    $unproven[] = $title;
                }
            }
        }

        static::assertSame([], $unproven, 'There is nothing to check in these.');
        static::assertEqualsCanonicalizing($rows[1], $described);
    }
}
