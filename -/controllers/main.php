<?php namespace ewma\controllers;

class Main extends \Controller
{
    public function sleep()
    {
        sleep(300);
    }

    public function stat()
    {
        $rows = file(abs_path('data/chat.txt'));

        $counts = [];

        $date = false;

        $firstDate = null;

        foreach ($rows as $row) {
            if (preg_match('/(\d{2}\.\d{2}\.2020)/', $row, $m)) {
                $date = $m[1];

                if (null === $firstDate) {
                    $firstDate = $date;
                }

                if (!isset($counts[$date])) {
                    $counts[$date] = 0;
                }

                $lastDate = $date;

                $counts[$date]++;
            } else {
                $counts[$date]++;
            }
        }

        $f = fopen(abs_path('data/out.csv'), 'w');

        $ldc = \Carbon\Carbon::parse($lastDate);
        $carbon = \Carbon\Carbon::parse($firstDate);

        do {
            $date = $carbon->addDay();

            $count = $counts[$date->format('d.m.Y')] ?? 0;


            fputcsv($f, [$date->format('d.m.Y'), $count]);

            $this->log($date->format('d.m.Y') . ' ' . $count);

        } while ($date <= $ldc);

//
//        foreach ($counts as $date => $count) {
//
//        }

        fclose($f);
    }
}
