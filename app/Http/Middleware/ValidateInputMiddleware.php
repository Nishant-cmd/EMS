<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ValidateInputMiddleware
{
    /**
     * Sensitive fields whose whitespace must not be trimmed.
     *
     * @var list<string>
     */
    private const array UNTRIMMED_FIELDS = [
        'password',
        'password_confirmation',
        'current_password',
    ];

    /**
     * Validate and sanitize incoming API request payloads and query parameters.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('POST') || $request->isMethod('PUT') || $request->isMethod('PATCH')) {
            $rawContent = $request->getContent();
            if ($request->isJson() && $rawContent !== '' && ! json_validate($rawContent)) {
                return response()->json([
                    'message' => 'Malformed JSON payload.',
                ], Response::HTTP_BAD_REQUEST);
            }
        }

        $input = $request->all();
        if ($this->containsNullByte($input)) {
            return response()->json([
                'message' => 'Input contains invalid characters.',
                'errors' => [
                    'input' => ['Input contains invalid null bytes.'],
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $paginationErrors = $this->validatePaginationQuery($request);
        if ($paginationErrors !== []) {
            return response()->json([
                'message' => 'Invalid pagination parameters.',
                'errors' => $paginationErrors,
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        /** @var array<string, mixed> $sanitized */
        $sanitized = $this->trimStrings($input);
        $request->merge($sanitized);

        return $next($request);
    }

    /**
     * Determine whether any value in the input tree contains a null byte.
     *
     * @param  array<mixed>  $data
     */
    private function containsNullByte(array $data): bool
    {
        foreach ($data as $value) {
            if (is_array($value) && $this->containsNullByte($value)) {
                return true;
            }

            if (is_string($value) && str_contains($value, "\0")) {
                return true;
            }
        }

        return false;
    }

    /**
     * Validate optional `page` and `per_page` query parameters.
     *
     * @return array<string, list<string>>
     */
    private function validatePaginationQuery(Request $request): array
    {
        $errors = [];

        if ($request->query->has('page')) {
            $page = filter_var($request->query('page'), FILTER_VALIDATE_INT);
            if ($page === false || $page < 1) {
                $errors['page'] = ['The page parameter must be an integer greater than or equal to 1.'];
            }
        }

        if ($request->query->has('per_page')) {
            $perPage = filter_var($request->query('per_page'), FILTER_VALIDATE_INT);
            if ($perPage === false || $perPage < 1 || $perPage > 100) {
                $errors['per_page'] = ['The per_page parameter must be an integer between 1 and 100.'];
            }
        }

        return $errors;
    }

    /**
     * Recursively trim string values except sensitive password fields.
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private function trimStrings(array $data): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $result[$key] = $this->trimStrings($value);

                continue;
            }

            if (is_string($value) && ! in_array((string) $key, self::UNTRIMMED_FIELDS, true)) {
                $result[$key] = trim($value);

                continue;
            }

            $result[$key] = $value;
        }

        return $result;
    }
}
