<?php

namespace Chikara\Helpers;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Pipeline;
use ReflectionFunction;
use Throwable;

/**
 * Queues steps and runs them, in order, on one value.
 *
 * pipe() builds one of these. then() appends a step, and get() sends the original value through
 * Laravel's pipeline. A closure with exactly one parameter receives only the current value, and
 * the value it returns becomes the next step's input. Any other callable is invoked as
 * callable($value, $next) and continues only when it calls $next. A class name is resolved from
 * the container, and its handle method is called with the same two arguments.
 */
class Pipe
{
    /**
     * Steps queued by then(), in the order they will run.
     *
     * @var array<int, callable|string>
     */
    protected array $pipes = [];

    /**
     * Whether get() wraps the whole run in a database transaction.
     */
    protected bool $useTransaction = false;

    /**
     * Callback used when a step throws. Null means get() rethrows the exception.
     */
    protected ?Closure $onError = null;

    /**
     * Store the value the steps will receive.
     *
     * Queued steps do not change this value. thenIf() reads it as it was passed here.
     *
     * @param  mixed  $passable  Value passed to the first step when get() runs.
     * @return void
     */
    public function __construct(
        protected mixed $passable
    ) {}

    /**
     * Append one step.
     *
     * A closure with exactly one parameter is wrapped so the pipeline can keep going: the closure
     * is called with the current value, and its return value is passed on. Every other callable
     * or class name is stored unchanged and executed by the Laravel pipeline.
     *
     * @param  callable|string  $pipe  One-parameter closure, pipeline callable, or class name.
     * @return self This instance, so another step can be queued.
     */
    public function then(callable|string $pipe): self
    {
        if ($pipe instanceof Closure && (new ReflectionFunction($pipe))->getNumberOfParameters() === 1) {
            $this->pipes[] = function ($passable, Closure $next) use ($pipe) {
                return $next($pipe($passable));
            };
        } else {
            $this->pipes[] = $pipe;
        }

        return $this;
    }

    /**
     * Append one step when $condition is truthy.
     *
     * A closure condition is called immediately with the original value, not with the value an
     * earlier step will produce when get() runs. A false condition leaves the queue unchanged.
     *
     * @param  bool|Closure  $condition  Flag, or closure that receives the original value.
     * @param  callable|string  $pipe  Step passed to then() when the condition is truthy.
     * @return self This instance.
     */
    public function thenIf(bool|Closure $condition, callable|string $pipe): self
    {
        $shouldRun = $condition instanceof Closure
            ? $condition($this->passable)
            : $condition;

        if ($shouldRun) {
            return $this->then($pipe);
        }

        return $this;
    }

    /**
     * Run the queued steps inside one database transaction.
     *
     * The transaction starts in get(). A step that throws rolls the transaction back before
     * catch() receives the exception.
     *
     * @return self This instance.
     */
    public function withTransaction(): self
    {
        $this->useTransaction = true;

        return $this;
    }

    /**
     * Replace the callback that handles a thrown step.
     *
     * The callback receives the exception and the original value. The value it returns becomes
     * the return value of get(). A later call replaces the callback stored before.
     *
     * @param  Closure  $callback  Handler invoked as callback($exception, $originalValue).
     * @return self This instance.
     */
    public function catch(Closure $callback): self
    {
        $this->onError = $callback;

        return $this;
    }

    /**
     * Run the queued steps and return the last value.
     *
     * After withTransaction(), the run happens inside DB::transaction(). When a step throws and
     * catch() stored a callback, that callback's return value is returned. With no callback, the
     * exception propagates.
     *
     * @return mixed The pipeline result, or the catch() result when a step throws.
     */
    public function get(): mixed
    {
        $execution = fn () => Pipeline::send($this->passable)
            ->through($this->pipes)
            ->thenReturn();

        try {
            return $this->useTransaction
                ? DB::transaction($execution)
                : $execution();
        } catch (Throwable $e) {
            if ($this->onError) {
                return ($this->onError)($e, $this->passable);
            }

            throw $e;
        }
    }
}
