<?php

namespace App\Support;

/**
 * The text a Vue or JS file has translated without writing it straight into $t('...'), for translations:strings:
 *   $t(open ? 'Hide' : 'Show')                a choice
 *   $t(verbs[step.do]), $t(this.note)         a list, computed or method of that name, in the file or one it shares
 *   :text="editing ? 'Done' : 'Customize'"    a prop a component passes through $t
 *   { text: open ? 'Hide' : 'Show' }          the lists those props take
 *   v-for="reason in reasons"                 what a translated name loops over
 *   this.error = 'Pick a hero.'               what a translated name is set to
 * A literal counts when it reads as text: a capital first and a small letter in it.
 */
class TranslatedText
{
    private const PROPS = 'text|heading|title|subtitle|label|all-label|button-text|buttonText|label-text|labelText|link-text|linkText|loading-label|loadingLabel|placeholder|hint|secondcaption|yLabel|y2Label|referenceLabel|tab1text|tab2text|tab3text|infoText1|infoText2|input';

    private const FIELDS = 'name|title|text|label|hint|heading|placeholder|subtitle|description|note';

    // Keys on the keyboard, programs, and the heroes and maps in sample pictures, which have names of their own
    private const NEVER = [
        'Escape', 'Enter', 'Tab', 'Request canceled', 'Request canceled by user',
        'Bottles', 'Lutris', 'Steam (Proton)', 'Wine', 'English', 'Zemill',
        'Abathur', 'Zeratul', 'Braxis Holdout', 'Cursed Hollow', 'Towers of Doom',
    ];

    // Sample rows under each kind of card, and the event page's list of talents
    private const SKIP = ['DashboardCatalogTile', 'XalatathRecap'];

    // Half a sentence with a value joined on, a|b|c, a file or folder, and code
    private const NOT_TEXT = '/\s$|\w\|\w|^\S*[\/\\\\]\S*[\/\\\\]|^[A-Z]:\\\\|^\S+\.\w{2,8}$|^[A-Z]\w*\.\w+\(|^\S+@\S+$|^[A-Z][a-z]+[A-Z]\w*$/';

    /** @var array<string, string> the code of every list, computed and method shared by other files, by name */
    private array $shared = [];

    /** @param array<string, string> $files path => source, of every file */
    public function __construct(private array $files)
    {
        foreach ($files as $source) {
            $source = $this->withoutComments($source);
            preg_match_all('/^export (?:const|function) (\w+)/m', $source, $names);
            foreach ($names[1] as $name) {
                $this->shared[$name] = $this->definition($source, $name);
            }
        }
    }

    /** @return array<int, string> */
    public function in(string $path): array
    {
        $source = $this->files[$path] = $this->withoutComments($this->files[$path]);
        $code = [];

        preg_match_all('/(?:\$t|\btranslate|(?<![\w$.])t)\(/', $source, $calls, PREG_OFFSET_CAPTURE);
        foreach ($calls[0] as [$call, $at]) {
            $code[] = $this->upTo($source, $at + strlen($call), ',)');
        }

        $own = [];
        if (in_array(pathinfo($path, PATHINFO_FILENAME), self::SKIP, true)) {
            return [];
        }

        preg_match_all('/<[a-z]+(?:-[a-z0-9]+)+\b(?:"[^"]*"|[^>"])*>/', $source, $tags);
        foreach ($tags[0] as $tag) {
            preg_match_all('/\s(?:'.self::PROPS.')="([^"{]*)"/', $tag, $plain);
            array_push($own, ...$plain[1]);
            preg_match_all('/\s(?::|v-bind:)(?:'.self::PROPS.')="([^"]*)"/', $tag, $bound);
            array_push($code, ...$bound[1]);
        }

        // Lists of tabs, columns and options
        preg_match_all('/(?<![\w$.?])(?:'.self::FIELDS.'):\s*(?=[\'"\w(])/', $source, $fields, PREG_OFFSET_CAPTURE);
        foreach ($fields[0] as [$field, $at]) {
            $code[] = $this->upTo($source, $at + strlen($field), ",;\n");
        }

        foreach ($code as $expression) {
            array_push($own, ...$this->follow($source, $expression));
        }

        $component = pathinfo($path, PATHINFO_FILENAME);
        preg_match("/^  name:\s*'(\w+)'/m", $source, $name);

        return array_values(array_unique(array_filter($own, fn ($text) => preg_match('/^(?:[A-Z]|:\w+ ).*[a-z]/', $text)
            && ! preg_match(self::NOT_TEXT, $text)
            && ! in_array($text, [...self::NEVER, $component, $name[1] ?? ''], true))));
    }

    /** Comments quote things too */
    private function withoutComments(string $source): string
    {
        return preg_replace(['/<!--.*?-->/s', '#(?<=^|[\s;,{}])//[^\n]*#m', '#^\s*/\*.*?\*/#ms'], '', $source);
    }

    /** The text an expression can come to, through the names it reads */
    private function follow(string $source, string $expression, array $seen = []): array
    {
        $found = $this->literals($expression);
        foreach (array_diff($this->names($expression), $seen) as $name) {
            $seen[] = $name;
            $behind = [$this->definition($source, $name) ?: ($this->shared[$name] ?? '')];

            preg_match_all('/\b(?:this|entry)\.'.$name.'\s*=\s*(?!=)/', $source, $set, PREG_OFFSET_CAPTURE);
            foreach ($set[0] as [$start, $at]) {
                $behind[] = $this->upTo($source, $at + strlen($start), ";\n");
            }
            preg_match_all('/v-for="\(?'.$name.'\b[^"]*?\s(?:in|of)\s([^"]+)"/', $source, $loops);
            array_push($behind, ...$loops[1]);

            foreach (array_filter($behind) as $code) {
                // Two steps from the page is as far as text is kept
                array_push($found, ...(count($seen) < 3 ? $this->follow($source, $code, $seen) : $this->literals($code)));
            }
        }

        return $found;
    }

    /** The text in quotes in some code, but not what something is compared with or looked up by */
    private function literals(string $code): array
    {
        preg_match_all('/\'((?:[^\'\\\\\n]|\\\\.)*)\'|"((?:[^"\\\\\n]|\\\\.)*)"/', $code, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        $texts = [];
        foreach ($found as $match) {
            [$quoted, $at] = $match[0];
            $before = rtrim(substr($code, 0, $at));
            $after = ltrim(substr($code, $at + strlen($quoted)));
            $compared = preg_match('/[=!]==?$/', $before) || preg_match('/^[=!]==?/', $after);
            $lookedUp = preg_match('/[\w$\])]\[$/', $before) && str_starts_with($after, ']');
            if (! $compared && ! $lookedUp) {
                $texts[] = stripslashes(end($match)[0]);
            }
        }

        return $texts;
    }

    /** What an expression reads: verbs of verbs[step.do], note of this.note */
    private function names(string $expression): array
    {
        $expression = preg_replace("/'(?:[^'\\\\]|\\\\.)*'/", '', $expression);
        preg_match_all('/(?<![\w$.])(?:this\.|file\.)?([A-Za-z_]\w*)/', $expression, $found);

        return array_unique(array_diff($found[1], ['this']));
    }

    /** The code behind a name: const x = ..., x: {...} or x() {...} */
    private function definition(string $source, string $name): string
    {
        $name = preg_quote($name, '/');
        if (preg_match('/^\s*(?:export )?(?:const|let) '.$name.'\s*=\s*/m', $source, $found, PREG_OFFSET_CAPTURE)) {
            return $this->upTo($source, $found[0][1] + strlen($found[0][0]), ';');
        }
        if (preg_match('/^\s*(?:export )?(?:async )?(?:function )?'.$name.'\([^()\n]*\)\s*\{/m', $source, $found, PREG_OFFSET_CAPTURE)) {
            return $this->upTo($source, $found[0][1] + strlen($found[0][0]), '}');
        }
        if (preg_match('/^\s*'.$name.':\s*(?=[\[{\']|[A-Z_]{3,}\b)/m', $source, $found, PREG_OFFSET_CAPTURE)) {
            return $this->upTo($source, $found[0][1] + strlen($found[0][0]), ',}');
        }

        return '';
    }

    /** The source from a place to the first of some characters outside any brackets and quotes */
    private function upTo(string $source, int $from, string $ends): string
    {
        $depth = 0;
        for ($at = $from, $length = strlen($source); $at < $length; $at++) {
            $character = $source[$at];
            if ($depth === 0 && str_contains($ends, $character)) {
                break;
            }
            if (str_contains('\'"`', $character)) {
                for ($at++; $at < $length && $source[$at] !== $character; $at++) {
                    $at += $source[$at] === '\\' ? 1 : 0;
                }
            } elseif (substr($source, $at, 2) === '//' && ($source[$at - 1] ?? '') !== ':') {
                $at = strpos($source, "\n", $at) ?: $length;
            } elseif (str_contains('([{', $character)) {
                $depth++;
            } elseif (str_contains(')]}', $character) && --$depth < 0) {
                break;
            }
        }

        return substr($source, $from, $at - $from);
    }
}
