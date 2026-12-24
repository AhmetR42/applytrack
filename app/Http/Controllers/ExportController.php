<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    public function __invoke(Request $request): StreamedResponse
    {
        $applications = $request->user()->jobApplications()->orderByDesc('applied_on')->get();

        return response()->streamDownload(function () use ($applications) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Company', 'Position', 'Location', 'Status', 'Applied on', 'Interview at', 'URL', 'Contact', 'Notes']);

            foreach ($applications as $application) {
                fputcsv($out, array_map(self::safeCell(...), [
                    $application->company,
                    $application->position,
                    $application->location,
                    $application->status->value,
                    $application->applied_on?->toDateString(),
                    $application->interview_at?->format('Y-m-d H:i'),
                    $application->url,
                    $application->contact_email,
                    $application->notes,
                ]));
            }

            fclose($out);
        }, 'applytrack-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Spreadsheet apps run cells that start with = + - @ (or a tab or
     * carriage return) as formulas. Prefix those with a quote so an exported
     * note can never run code on the computer that opens the file.
     */
    public static function safeCell(mixed $value): mixed
    {
        if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
