<?php

namespace App\Services\Docs;

use BackedEnum;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Enum;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use ReflectionClassConstant;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;
use Stringable;
use Throwable;
use UnitEnum;

/**
 * Validation rules of an API action, for the generated API reference: its FormRequest's rules(),
 * or the array literals the action passes to $request->validate().
 */
class RuleExtractor
{
    private const VALIDATE_METHODS = ['validate' => 0, 'validateWithBag' => 1]; // method => index of the rules argument

    private const DATE_PARAMETER = '/(?<=:)\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/'; // e.g. after_or_equal:<ISO 8601 date>

    /** @return array<string, array<int, string>> field => rules, e.g. ['amount' => ['required', 'numeric']] */
    public function for(ReflectionMethod $action): array
    {
        foreach ($action->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof ReflectionNamedType && is_subclass_of($type->getName(), FormRequest::class)) {
                return $this->formRequestRules($type->getName());
            }
        }

        return $this->sourceRules($action, function (Node $node) {
            if (! $node instanceof Node\Expr\MethodCall || ! $node->name instanceof Node\Identifier) {
                return null;
            }
            $index = self::VALIDATE_METHODS[$node->name->toString()] ?? null;

            return $index === null ? null : ($node->args[$index] ?? null)?->value;
        });
    }

    /** @param  class-string<FormRequest>  $class */
    private function formRequestRules(string $class): array
    {
        try {
            $request = $class::create('/', Request::METHOD_POST);
            $request->setContainer(app());

            return $this->normalize(app()->call([$request, 'rules']));
        } catch (Throwable) {
            // rules() that need a signed-in user or a route model: read the returned array from the source instead.
            return $this->sourceRules(new ReflectionMethod($class, 'rules'), fn (Node $node) => $node instanceof Node\Stmt\Return_ ? $node->expr : null);
        }
    }

    /** @param  callable(Node): ?Node\Expr  $rulesOf  returns the rules expression of a matching node */
    private function sourceRules(ReflectionMethod $method, callable $rulesOf): array
    {
        $ast = (new ParserFactory)->createForNewestSupportedVersion()->parse((string) file_get_contents($method->getFileName()));
        $ast = (new NodeTraverser(new NameResolver))->traverse($ast ?? []);
        $finder = new NodeFinder;

        $body = $finder->findFirst($ast, fn (Node $node) => $node instanceof Node\Stmt\ClassMethod && $node->name->toString() === $method->getName());

        $rules = [];
        foreach ($finder->find($body?->stmts ?? [], fn (Node $node) => $rulesOf($node) !== null) as $node) {
            $rules += $this->expressionRules($rulesOf($node), $method->class);
        }

        return $rules;
    }

    /** Rules from a source expression: a class constant, or an array literal with string keys (spreads and computed keys are skipped). */
    private function expressionRules(Node\Expr $expression, string $class): array
    {
        if ($expression instanceof Node\Expr\ClassConstFetch) {
            return $this->normalize($this->constant($expression, $class));
        }
        if (! $expression instanceof Node\Expr\Array_) {
            return [];
        }

        $rules = [];
        foreach ($expression->items as $item) {
            if (! $item?->key instanceof Node\Scalar\String_) {
                continue; // spreads and computed keys can't be read statically
            }
            $rules[$item->key->value] = match (true) {
                $item->value instanceof Node\Scalar\String_ => explode('|', $item->value->value),
                $item->value instanceof Node\Expr\ClassConstFetch => $this->normalizeRules($this->constant($item->value, $class)),
                $item->value instanceof Node\Expr\Array_ => array_map(fn (?Node\ArrayItem $rule) => $this->describe($rule?->value), $item->value->items),
                default => [],
            };
        }

        return $rules;
    }

    /** A rule written in source: a string, Rule::enum(X::class) (as its values) or another Rule:: helper by name. */
    private function describe(?Node $node): string
    {
        if ($node instanceof Node\Scalar\String_) {
            return $node->value;
        }
        $only = [];
        while ($node instanceof Node\Expr\MethodCall) { // Rule::enum(X::class)->only([X::A, X::B])
            $values = $node->args[0] ?? null;
            if ($node->name instanceof Node\Identifier && $node->name->toString() === 'only' && $values instanceof Node\Arg && $values->value instanceof Node\Expr\Array_) {
                $only = array_map(fn (?Node\ArrayItem $item) => $item?->value, $values->value->items);
            }
            $node = $node->var;
        }
        if (! $node instanceof Node\Expr\StaticCall || ! $node->name instanceof Node\Identifier) {
            return 'custom';
        }

        $name = Str::lower($node->name->toString());
        $argument = $node->args[0] ?? null;
        if ($name !== 'enum' || ! $argument instanceof Node\Arg || ! $argument->value instanceof Node\Expr\ClassConstFetch) {
            return $name;
        }

        $type = $argument->value->class->toString();
        $cases = array_map(fn (?Node\Expr $case) => $case instanceof Node\Expr\ClassConstFetch ? $this->constant($case, $type) : null, $only);

        return $this->enumRule($type, array_filter($cases));
    }

    /**
     * An enum rule as the allowed values, e.g. in:"wallet","card".
     *
     * @param  array<int, UnitEnum>  $only
     * @param  array<int, UnitEnum>  $except
     */
    private function enumRule(string $type, array $only = [], array $except = []): string
    {
        $cases = array_filter($only ?: $type::cases(), fn (UnitEnum $case) => ! in_array($case, $except, true));

        return 'in:'.implode(',', array_map(fn (UnitEnum $case) => '"'.($case instanceof BackedEnum ? $case->value : $case->name).'"', $cases));
    }

    /** The value of a class constant named in the source, with self:: and static:: meaning $class. */
    private function constant(Node\Expr\ClassConstFetch $fetch, string $class): mixed
    {
        $owner = $fetch->class instanceof Node\Name && ! in_array($fetch->class->toLowerString(), ['self', 'static'], true)
            ? $fetch->class->toString()
            : $class;

        return (new ReflectionClassConstant($owner, $fetch->name->toString()))->getValue(); // private constants too
    }

    /** @param  array<string, mixed>  $rules */
    private function normalize(array $rules): array
    {
        return array_map(fn (mixed $fieldRules) => $this->normalizeRules($fieldRules), $rules);
    }

    /** @return array<int, string> */
    private function normalizeRules(mixed $rules): array
    {
        return array_map(fn (mixed $rule) => match (true) {
            is_string($rule) => $this->relativeDate($rule),
            $rule instanceof Enum => $this->enumRule(...array_map(fn (string $property) => (new ReflectionProperty($rule, $property))->getValue($rule), ['type', 'only', 'except'])),
            $rule instanceof Stringable => (string) $rule,
            is_object($rule) => Str::lower(class_basename($rule)),
            default => 'custom',
        }, is_string($rules) ? explode('|', $rules) : (array) $rules);
    }

    /** A date computed from now() reads as "30 minutes from now", not as the moment the reference was built. */
    private function relativeDate(string $rule): string
    {
        return preg_replace_callback(self::DATE_PARAMETER, fn (array $date) => Date::parse($date[0])->diffForHumans(['options' => CarbonInterface::ROUND]), $rule);
    }
}
