<?php

declare(strict_types=1);

use App\Support\SafeMarkdown;

it('strips script tags, unsafe HTML, and javascript links while keeping safe markdown', function () {
    $input = "<script>alert('xss')</script>\n\n**Exam notice**\n\n<img src=x onerror=alert(1)>\n\n[Click](javascript:alert(1)) and [Safe](https://college.edu)";

    $html = SafeMarkdown::render($input);

    expect($html)
        ->toContain('<strong>Exam notice</strong>')
        ->toContain('href="https://college.edu"')
        ->not->toContain('<script')
        ->not->toContain('alert(')
        ->not->toContain('<img')
        ->not->toContain('onerror')
        ->not->toContain('javascript:');
});
