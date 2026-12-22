<?php

namespace Chikara\Embed;

use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\EntityContext;
use Chikara\EntityCreate;
use Chikara\EntityDefinition;
use Chikara\EntityEdit;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * AJAX form responses for an embedded create, update, or delete.
 *
 * FIELD and HEADER mark a request as a fragment. CHECK_FIELD and CHECK_HEADER, together with that
 * mark, ask for validation only. REFRESH_FIELD names the page region to refresh after a failure or
 * a success. LISTING_FIELD carries an embed token whose listing HTML is returned on success. A
 * check that passes returns JSON valid true. A validation failure re-renders the form as HTML with
 * status 422. A success without a refresh field returns JSON ok. An empty refresh selector asks
 * the caller to reload. A refresh selector with a listing token returns that listing HTML.
 */
final class Fragment
{
    public const FIELD = '_chikara_fragment';

    public const HEADER = 'X-Chikara-Fragment';

    public const CHECK_FIELD = '_chikara_check';

    public const CHECK_HEADER = 'X-Chikara-Check';

    public const REFRESH_FIELD = '_chikara_refresh';

    public const LISTING_FIELD = '_chikara_listing';

    /**
     * Detect a fragment submit.
     *
     * @param  Request  $request  Request that may carry the fragment field or header.
     * @return bool True when the field or the header is "1".
     */
    public static function requested(Request $request): bool
    {
        return (string) $request->input(self::FIELD) === '1'
            || $request->headers->get(self::HEADER) === '1';
    }

    /**
     * Detect a validation-only fragment submit.
     *
     * @param  Request  $request  Request already tested as a fragment.
     * @return bool True when this is a fragment and the check field or header is "1".
     */
    public static function checking(Request $request): bool
    {
        if (! self::requested($request)) {
            return false;
        }

        return (string) $request->input(self::CHECK_FIELD) === '1'
            || $request->headers->get(self::CHECK_HEADER) === '1';
    }

    /**
     * Build the response for a check that passed.
     *
     * @return Response JSON {"valid": true} with the X-Chikara-Valid header, status 200.
     */
    public static function valid(): Response
    {
        return response()->json(['valid' => true], 200, [
            'X-Chikara-Valid' => '1',
        ]);
    }

    /**
     * Re-render the form with the validation errors.
     *
     * @param  Request  $request  Failed request. Its input is flashed, except the token and password fields.
     * @param  EntityDefinition  $definition  Definition used to rebuild the form.
     * @param  string  $operation  "create", "update", or anything else, which rebuilds the delete form.
     * @param  string|null  $id  Record id for update and delete. Cast to string. Ignored for create.
     * @param  ValidationException  $exception  Validator whose errors are shared with the view.
     * @return Response The form HTML with status 422. A refresh field on the request limits the form to that region.
     */
    public static function invalid(Request $request, EntityDefinition $definition, string $operation, ?string $id, ValidationException $exception): Response
    {
        $request->session()->flashInput(Arr::except($request->input(), self::hiddenInput($definition, $operation)));

        $errors = new ViewErrorBag;
        $errors->put('default', $exception->validator->errors());
        view()->share('errors', $errors);

        $form = match ($operation) {
            'create' => Form::create($definition::class),
            'update' => Form::update($definition::class, (string) $id),
            default => Form::delete($definition::class, (string) $id),
        };

        $sign = Sign::fromRequest($request);

        if ($sign instanceof Sign) {
            $expected = $operation === 'create' ? 'create' : ($operation === 'update' ? 'update' : 'delete');
            $sign->assertFits($definition::class, $expected, $operation === 'create' ? null : (string) $id);
            $form->restoreAllow($sign->allow);
            $form->restoreWith($sign->with);
        }

        if ($request->exists(self::REFRESH_FIELD)) {
            $form = $form->refresh((string) $request->input(self::REFRESH_FIELD));
        }

        return response($form->toHtml(), 422);
    }

    /**
     * Build the response after a fragment save or delete.
     *
     * @param  Request  $request  Request that may carry a refresh selector and a listing token.
     * @return Response JSON ok, JSON reload, the listing HTML, or JSON refresh. The refresh header carries the selector when one was sent.
     */
    public static function succeeded(Request $request): Response
    {
        if (! $request->exists(self::REFRESH_FIELD)) {
            return response()->json(['ok' => true]);
        }

        $selector = str_replace(["\r", "\n"], '', (string) $request->input(self::REFRESH_FIELD));

        if ($selector === '') {
            return response()->json(['reload' => true], 200, [
                'X-Chikara-Reload' => '1',
            ]);
        }

        $token = $request->input(self::LISTING_FIELD);

        if (is_string($token) && $token !== '') {
            return response(Listing::fromToken($token)->toHtml(), 200, [
                'X-Chikara-Refresh' => $selector,
            ]);
        }

        return response()->json(['refresh' => $selector], 200, [
            'X-Chikara-Refresh' => $selector,
        ]);
    }

    /**
     * Name the inputs that must not be flashed back.
     *
     * @param  EntityDefinition  $definition  Definition whose create or edit scheme is scanned for password fields.
     * @param  string  $operation  "create" or "update". Any other operation only excludes the token.
     * @return list<string> "_token" plus the password attribute names found on that scheme.
     */
    private static function hiddenInput(EntityDefinition $definition, string $operation): array
    {
        $names = ['_token'];
        $context = self::operationContext($definition, $operation);

        if ($context === null || ! method_exists($context, 'scheme')) {
            return $names;
        }

        foreach ($context->scheme() as $attribute) {
            if ($attribute instanceof EntityBlueprintAttribute && $attribute->field()->type() === 'password') {
                $names[] = $attribute->name;
            }
        }

        return $names;
    }

    /**
     * Instantiate the create or edit context used to find password fields.
     *
     * @param  EntityDefinition  $definition  Definition whose namespace holds Create or Edit.
     * @param  string  $operation  "create" or "update". Any other value returns null.
     * @return EntityContext|null The context, or null when the operation is neither, the class is missing, or it has the wrong parent.
     */
    private static function operationContext(EntityDefinition $definition, string $operation): ?EntityContext
    {
        $name = match ($operation) {
            'create' => 'Create',
            'update' => 'Edit',
            default => null,
        };

        if ($name === null) {
            return null;
        }

        $separator = strrpos($definition::class, '\\');

        if ($separator === false) {
            return null;
        }

        $class = substr($definition::class, 0, $separator).'\\'.$name;
        $expected = $name === 'Create' ? EntityCreate::class : EntityEdit::class;

        if (! class_exists($class) || ! is_subclass_of($class, $expected)) {
            return null;
        }

        $context = app()->make($class, ['definition' => $definition]);

        if (! $context instanceof EntityContext) {
            return null;
        }

        $sign = Sign::fromRequest();

        if ($sign instanceof Sign && $sign->definition === $definition::class) {
            $context->useWith($sign->with);
        }

        return $context;
    }
}
