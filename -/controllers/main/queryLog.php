<?php namespace ewma\controllers\main;

class QueryLog extends \Controller
{
    public function enable()
    {
        $this->d(':enabled', true, RR);

        return dt();
    }

    public function disable()
    {
        $this->d(':enabled', false, RR);

        return dt();
    }

    public function drop()
    {
        $filesPaths = glob(abs_path('logs/mysql/requests/*.sql'));

        foreach ($filesPaths as $filePath) {
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }

        return dt();
    }

    public function dropOld()
    {
        $maxFilesToKeep = 10;
        $directory = 'logs/mysql/requests';

        if (!is_dir($directory)) {
            return;
        }

        $iterator = new \FilesystemIterator($directory);
        $files = [];

        foreach ($iterator as $fileInfo) {
            if ($fileInfo->isFile()) {
                $files[$fileInfo->getFilename()] = $fileInfo->getMTime();
            }
        }

        if (count($files) <= $maxFilesToKeep) {
            return;
        }

        arsort($files);

        $filesToKeep = array_slice($files, 0, $maxFilesToKeep, true);

        foreach ($files as $filename => $mtime) {
            if (!array_key_exists($filename, $filesToKeep)) {
                @unlink($directory . DIRECTORY_SEPARATOR . $filename);
            }
        }
    }

    public function getRequestsSummary()
    {
        $directory = 'logs/mysql/requests';

        $totalRequestDuration = 0;
        $totalSqlDuration = 0;
        $totalQueries = 0;

        // Получаем список текстовых файлов в директории
        $files = glob($directory . '/*.log');

        foreach ($files as $file) {
            $content = file_get_contents($file);

            // Парсим значения из файла
            if (preg_match('/request duration\.*:\s*([0-9.]+)/', $content, $matches)) {
                $totalRequestDuration += (float)$matches[1];
            }

            if (preg_match('/sql duration\.*:\s*([0-9.]+)/', $content, $matches)) {
                $totalSqlDuration += (float)$matches[1];
            }

            if (preg_match('/queries\.*:\s*([0-9]+)/', $content, $matches)) {
                $totalQueries += (int)$matches[1];
            }
        }

        // Вычисляем sql duration rate на основе сумм
        $sqlDurationRate = ($totalRequestDuration > 0)
            ? ($totalSqlDuration / $totalRequestDuration) * 100
            : 0;

        return [
            'total_request_duration' => $totalRequestDuration,
            'total_sql_duration'     => $totalSqlDuration,
            'sql_duration_rate'      => round($sqlDurationRate, 2) . '%',
            'total_queries'          => $totalQueries,
            'total_requests'         => count($files),
            'queries_per_request'    => round($totalQueries / count($files), 2),
        ];
    }

    public function setMaxRequests()
    {
        $this->d(':settings/max_requests', $this->data('value'), RR);

        return dt();
    }

    public function analyze()
    {
        $linesCount = 100000;

        //

        $statements = [];
        $queries = [];

        $durationsByStatements = [];
        $avgDurationsByStatements = [];

        $durationsByQueries = [];
        $avgDurationsByQueries = [];

        $countsByStatements = [];
        $countsByQueries = [];

        //

        $filename = 'logs/mysql/queries_data.log';

        $file = fopen($filename, 'r');

        $lines = [];
        $totalLines = 0;

        // Сначала подсчитываем общее количество строк
        while (fgets($file)) {
            $totalLines++;
        }

        // Вычисляем с какой строки начинать чтение
        $startLine = max(0, $totalLines - $linesCount);

        // Перематываем файл
        rewind($file);

        $currentLineNum = 0;

        // Читаем нужные строки
        while ($currentLineNum < $totalLines) {
            $line = fgets($file);

            if ($currentLineNum >= $startLine) {
                $data = _j($line);

                if (is_array($data)) {
                    [$appIRC, $duration, $statement, $query] = array_values($data);

                    // statements

                    $statementMd5 = md5($statement);

                    $statements[$statementMd5] = $statement;

                    if (!isset($durationsByStatements[$statementMd5])) {
                        $durationsByStatements[$statementMd5] = 0;
                    }

                    $durationsByStatements[$statementMd5] += $duration;

                    if (!isset($countsByStatements[$statementMd5])) {
                        $countsByStatements[$statementMd5] = 0;
                    }

                    $countsByStatements[$statementMd5]++;

                    // queries

                    $queryMd5 = md5($query);

                    $queries[$queryMd5] = $query;

                    if (!isset($durationsByQueries[$queryMd5])) {
                        $durationsByQueries[$queryMd5] = 0;
                    }

                    $durationsByQueries[$queryMd5] += $duration;

                    if (!isset($countsByQueries[$queryMd5])) {
                        $countsByQueries[$queryMd5] = 0;
                    }

                    $countsByQueries[$queryMd5]++;
                }
            }

            $currentLineNum++;

            if (count($lines) >= $linesCount) {
                break;
            }
        }

        $topsLimit = $this->data('tops_limit') ?: 10;
        $topsReportFilePath = abs_path('logs/mysql/reports/tops.sql');

        write($topsReportFilePath);
        $topsReportFile = fopen($topsReportFilePath, 'w');

        //
        // statements durations
        //

        foreach ($durationsByStatements as $statementMd5 => $duration) {
            $avgDurationsByStatements[$statementMd5] = $duration / $countsByStatements[$statementMd5];
        }

        fwrite($topsReportFile, "\n");
        fwrite($topsReportFile, "---- statements durations ----" . "\n");
        fwrite($topsReportFile, "\n");

        $reportFilePath = abs_path('logs/mysql/reports/statements_durations.sql');

        write($reportFilePath);
        $reportFile = fopen($reportFilePath, 'w');

        $durationsOrderSource = $this->data('sort_by_avg') ? $avgDurationsByStatements : $durationsByStatements;
        arsort($durationsOrderSource);

        $n = 0;
        foreach ($durationsOrderSource as $statementMd5 => $_) {
            $statement = $statements[$statementMd5];
            $avgDuration = \ewma\Data\Formats\Numeric::parseDecimal($avgDurationsByStatements[$statementMd5], 2);
            $duration = \ewma\Data\Formats\Numeric::parseDecimal($durationsByStatements[$statementMd5], 2);

            $reportRow = '[' . str_pad($avgDuration, 8, ' ', STR_PAD_LEFT) . ' ' . str_pad($duration, 9, ' ', STR_PAD_LEFT) . '] ' . $statement . "\n";

            fwrite($reportFile, $reportRow);

            if ($n++ < $topsLimit) {
                fwrite($topsReportFile, $reportRow);
            }
        }

        fclose($reportFile);

        //
        // statements counts
        //

        fwrite($topsReportFile, "\n");
        fwrite($topsReportFile, "---- statements counts ----" . "\n");
        fwrite($topsReportFile, "\n");

        $reportFilePath = abs_path('logs/mysql/reports/statements_counts.sql');

        write($reportFilePath);
        $reportFile = fopen($reportFilePath, 'w');

        arsort($countsByStatements);

        $n = 0;
        foreach ($countsByStatements as $statementMd5 => $count) {
            $statement = $statements[$statementMd5];

            $reportRow = '[' . str_pad($count, 18, ' ', STR_PAD_LEFT) . '] ' . $statement . "\n";

            fwrite($reportFile, $reportRow);

            if ($n++ < $topsLimit) {
                fwrite($topsReportFile, $reportRow);
            }
        }

        fclose($reportFile);

        //
        // queries durations
        //

        foreach ($durationsByQueries as $queryMd5 => $duration) {
            $avgDurationsByQueries[$queryMd5] = $duration / $countsByQueries[$queryMd5];
        }

        fwrite($topsReportFile, "\n");
        fwrite($topsReportFile, "---- queries durations ----" . "\n");
        fwrite($topsReportFile, "\n");

        $reportFilePath = abs_path('logs/mysql/reports/queries_durations.sql');

        write($reportFilePath);
        $reportFile = fopen($reportFilePath, 'w');

        $durationsOrderSource = $this->data('sort_by_avg') ? $avgDurationsByQueries : $durationsByQueries;

        arsort($durationsOrderSource);

        $n = 0;
        foreach ($durationsOrderSource as $queryMd5 => $_) {
            $query = $queries[$queryMd5];
            $avgDuration = \ewma\Data\Formats\Numeric::parseDecimal($avgDurationsByQueries[$queryMd5], 2);
            $duration = \ewma\Data\Formats\Numeric::parseDecimal($durationsByQueries[$queryMd5], 2);

            $reportRow = '[' . str_pad($avgDuration, 8, ' ', STR_PAD_LEFT) . ' ' . str_pad($duration, 9, ' ', STR_PAD_LEFT) . '] ' . $query . "\n";

            fwrite($reportFile, $reportRow);

            if ($n++ < $topsLimit) {
                fwrite($topsReportFile, $reportRow);
            }
        }

        fclose($reportFile);

        //
        // queries counts
        //

        fwrite($topsReportFile, "\n");
        fwrite($topsReportFile, "---- queries counts ----" . "\n");
        fwrite($topsReportFile, "\n");

        $reportFilePath = abs_path('logs/mysql/reports/queries_counts.sql');

        write($reportFilePath);
        $reportFile = fopen($reportFilePath, 'w');

        arsort($countsByQueries);

        $n = 0;
        foreach ($countsByQueries as $queryMd5 => $count) {
            $query = $queries[$queryMd5];

            $reportRow = '[' . str_pad($count, 18, ' ', STR_PAD_LEFT) . '] ' . $query . "\n";

            fwrite($reportFile, $reportRow);

            if ($n++ < $topsLimit) {
                fwrite($topsReportFile, $reportRow);
            }
        }

        fclose($reportFile);

        //

        fclose($topsReportFile);
    }
}
