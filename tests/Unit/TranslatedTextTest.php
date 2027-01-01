<?php

namespace Tests\Unit;

use App\Support\TranslatedText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TranslatedTextTest extends TestCase
{
    /** Ways a page can pass text to $t without writing it there */
    public static function forms(): array
    {
        return [
            'a choice' => ["{{ \$t(open ? 'Hide nav' : 'Show nav') }}", ['Hide nav', 'Show nav']],
            'a choice by a word' => ["{{ \$t(row.advice === 'Aim' ? 'Aim for it' : 'Ban it') }}", ['Aim for it', 'Ban it']],
            'a choice in a prop' => ["<custom-button :text=\"editing ? 'Done' : 'Customize'\"></custom-button>", ['Done', 'Customize']],
            'a plain prop on any component' => ['<toggle-chip text="Use linked card"></toggle-chip>', ['Use linked card']],
            'a list by key' => ["{{ \$t(verbs[step.do]) }}\n      verbs: { keep: 'Keep', only: 'Only in' },", ['Keep', 'Only in']],
            'a computed' => ["{{ \$t(hint) }}\n    hint() {\n      return this.a ? 'Pick what' : 'One per';\n    },", ['Pick what', 'One per']],
            'a message set later' => ["{{ \$t(error) }}\n        this.error = 'Pick the player.';", ['Pick the player.']],
            'a loop' => ["<p v-for=\"reason in reasons\">{{ \$t(reason) }}</p>\n      reasons: [\n        'You pressed Cancel.',\n      ],", ['You pressed Cancel.']],
            'a list of tabs' => ["tabs: [{ key: 'desc', text: this.up ? 'High first' : 'Low first' }]", ['High first', 'Low first']],
            'shared by another file' => ['{{ $t(KINDS[kind]) }}', ['Passes hero']],
        ];
    }

    #[DataProvider('forms')]
    public function test_finds_text_written_as(string $source, array $expected): void
    {
        $text = new TranslatedText(['Page.vue' => $source, 'kinds.js' => "export const KINDS = { hero: 'Passes hero' };"]);

        $this->assertEqualsCanonicalizing($expected, $text->in('Page.vue'));
    }

    public function test_leaves_out_what_is_not_text(): void
    {
        $text = new TranslatedText(['Page.vue' => "// \$t('In a comment')\n<custom-button :text=\"'Team ' + name\" :href=\"'/Page'\"></custom-button>\n{{ \$t(kind === 'Hero Name' ? label : rows['Win Rate']) }}"]);

        $this->assertSame([], $text->in('Page.vue'));
    }

    public function test_finds_the_dashboards_labels(): void
    {
        $files = [];
        $root = dirname(__DIR__, 2).'/resources/js';
        foreach ([...glob($root.'/components/Dashboard/*.vue'), ...glob($root.'/utils/*.js')] as $path) {
            $files[$path] = file_get_contents($path);
        }

        $text = new TranslatedText($files);
        $found = array_merge(...array_map(fn ($path) => $text->in($path), array_keys($files)));

        foreach (['Customize', 'Hide nav', 'Work out', 'Keep', 'Only in', 'Bars', 'Heatmap', 'Passes hero', 'Use linked card', 'Opacity', 'Use a saved recipe', 'Full Build Games'] as $label) {
            $this->assertContains($label, $found);
        }
    }
}
