<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cour;
use App\Models\EmploiDuTemps;
use App\Models\Groupe;
use App\Models\Salle;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalyseDonneesController extends Controller
{
    /**
     * Analyse des données (taux d'occupation) depuis l'emploi du temps réel.
     */
    public function index(Request $request)
    {
        $salleId = $request->integer('salle_id');
        $coursId = $request->integer('cours_id');
        $groupeId = $request->integer('groupe_id');
        $typeSeance = $request->input('type_seance');
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');

        $salles = Salle::orderBy('nom')->get(['id', 'nom', 'capacite', 'type', 'disponible']);
        $cours = Cour::orderBy('nom')->get(['id', 'nom']);
        $groupes = Groupe::orderBy('nom')->get(['id', 'nom']);

        $rows = $this->emploiDuTempsAnalyseQuery($request)
            ->with(['salle:id,nom', 'cours:id,nom', 'groupe:id,nom'])
            ->orderBy('jour')
            ->orderBy('heure_debut')
            ->get();

        // 2) Cas vide
        if ($rows->isEmpty()) {
            return view('admin.analyse_donnees.index', [
                'salles' => $salles,
                'cours' => $cours,
                'groupes' => $groupes,
                'salleId' => $salleId,
                'coursId' => $coursId,
                'groupeId' => $groupeId,
                'typeSeance' => $typeSeance,
                'dateFrom' => $dateFrom,
                'dateTo' => $dateTo,
                'days' => ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'],
                'hoursLabels' => [],
                'roomHeatmapZ' => [],
                'roomHeatmapRows' => [],
                'gantt' => ['labels' => [], 'starts' => [], 'ends' => [], 'rooms' => [], 'colors' => []],
                'courseScatter' => ['labels' => [], 'sessions' => [], 'hours' => []],
                'typePie' => ['labels' => [], 'values' => []],
                'conflicts' => [],
                'topRooms' => ['labels' => [], 'rates' => []],
                'dayBar' => ['labels' => [], 'rates' => []],
                'summary' => [
                    'roomsCount' => 0,
                    'scheduledHours' => 0,
                    'avgOccupationPct' => 0,
                    'entriesCount' => 0,
                    'conflictsCount' => 0,
                    'coursesCount' => $cours->count(),
                    'groupsCount' => $groupes->count(),
                ],
            ]);
        }

        // 3) Paramètres axes (jours/heures)
        $dayOrder = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
        $daysInData = $rows->pluck('jour')->unique()->all();
        $days = array_values(array_filter($dayOrder, fn ($d) => in_array($d, $daysInData, true)));
        if (count($days) === 0) {
            $days = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
        }

        $timeBounds = $this->computeTimeBounds($rows);
        $hoursLabels = $timeBounds['hoursLabels'];
        $hours = $timeBounds['hours']; // liste d'heures (int) représentant des slots [h:00..(h+1):00]

        if (empty($hours)) {
            // fallback
            $hours = range(8, 17);
            $hoursLabels = array_map(fn ($h) => sprintf('%02d:00', $h), $hours);
        }

        $selectedSalleIds = $this->resolveSelectedRooms($rows, $salleId);
        $roomsCount = count($selectedSalleIds);
        if ($roomsCount === 0) {
            $roomsCount = 1; // sécurité
        }

        // 4) Calcul occupation : minutes par cellule et par salle
        $calc = $this->calculateOccupation($rows, $days, $hours, $selectedSalleIds);

        // 5) Résumé et indicateurs
        $roomHeatmap = $this->buildRoomHeatmap($rows, $selectedSalleIds, $days, $hours);
        $gantt = $this->buildGanttTimeline($rows);
        $courseScatter = $this->buildCourseScatter($rows);
        $typePie = $this->buildTypePie($rows);
        $conflicts = $this->detectConflicts($rows);

        $summary = [
            'roomsCount' => $roomsCount,
            'scheduledHours' => round($calc['totalMinutes'] / 60, 2),
            'avgOccupationPct' => round($calc['avgOccupationPct'], 2),
            'entriesCount' => $rows->count(),
            'conflictsCount' => count($conflicts),
            'coursesCount' => $cours->count(),
            'groupsCount' => $groupes->count(),
        ];

        $roomBar = $calc['roomBar'];
        $dayBar = $calc['dayBar'];
        $typeBar = $calc['typeBar'];

        return view('admin.analyse_donnees.index', [
            'salles' => $salles,
            'cours' => $cours,
            'groupes' => $groupes,
            'salleId' => $salleId,
            'coursId' => $coursId,
            'groupeId' => $groupeId,
            'typeSeance' => $typeSeance,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'days' => $days,
            'hoursLabels' => $hoursLabels,
            'roomHeatmapZ' => $roomHeatmap['heatmapZ'],
            'roomHeatmapLabels' => $roomHeatmap['labels'],
            'roomHeatmapDays' => $roomHeatmap['days'],
            'gantt' => $gantt,
            'courseScatter' => $courseScatter,
            'typePie' => $typePie,
            'conflicts' => $conflicts,
            'topRooms' => $roomBar,
            'dayBar' => $dayBar,
            'typeBar' => $typeBar,
            'summary' => $summary,
        ]);
    }

    /**
     * Export CSV des créneaux d'emploi du temps (mêmes filtres que la page).
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $rows = $this->emploiDuTempsAnalyseQuery($request)
            ->with(['salle:id,nom', 'cours:id,nom'])
            ->orderBy('salle_id')
            ->orderBy('jour')
            ->orderBy('heure_debut')
            ->get();

        // TSV (tab-separated values) = le plus fiable pour Excel (pas dépendant du séparateur local).
        $filename = 'analyse_occupation_creneaux_' . now()->format('Y-m-d_His') . '.tsv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($out, [
                'emploi_du_temps_id',
                'salle_id',
                'salle_nom',
                'cours_id',
                'cours_nom',
                'groupe_id',
                'jour',
                'type_seance',
                'heure_debut',
                'heure_fin',
                'duree_minutes',
                'duree_heures',
                'date_debut',
                'date_fin',
            ], "\t");

            foreach ($rows as $r) {
                $startMin = $this->timeToMinutes($r->heure_debut);
                $endMin = $this->timeToMinutes($r->heure_fin);
                $durationMinutes = max(0, $endMin - $startMin);

                fputcsv($out, [
                    $r->id,
                    $r->salle_id,
                    $r->salle?->nom ?? '',
                    $r->cours_id,
                    $r->cours?->nom ?? '',
                    $r->groupe_id,
                    $r->jour,
                    $r->type_seance,
                    $r->heure_debut,
                    $r->heure_fin,
                    $durationMinutes,
                    round($durationMinutes / 60, 2),
                    $r->date_debut?->format('Y-m-d'),
                    $r->date_fin?->format('Y-m-d'),
                ], "\t");
            }
        }, $filename, [
            'Content-Type' => 'text/tab-separated-values; charset=UTF-8',
        ]);
    }

    /**
     * Requête de base pour l’analyse (heatmap) et l’export : mêmes filtres GET.
     */
    private function emploiDuTempsAnalyseQuery(Request $request)
    {
        $salleId = $request->integer('salle_id');
        $coursId = $request->integer('cours_id');
        $groupeId = $request->integer('groupe_id');
        $typeSeance = $request->input('type_seance');
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');

        $query = EmploiDuTemps::query()
            ->select([
                'id',
                'cours_id',
                'groupe_id',
                'salle_id',
                'jour',
                'heure_debut',
                'heure_fin',
                'type_seance',
                'date_debut',
                'date_fin',
            ]);

        if (!empty($salleId)) {
            $query->where('salle_id', $salleId);
        }

        if (!empty($coursId)) {
            $query->where('cours_id', $coursId);
        }

        if (!empty($groupeId)) {
            $query->where('groupe_id', $groupeId);
        }

        if (!empty($typeSeance)) {
            $query->where('type_seance', $typeSeance);
        }

        if (!empty($dateFrom) && !empty($dateTo)) {
            $query->where(function ($q) use ($dateFrom, $dateTo) {
                $q->whereBetween('date_debut', [$dateFrom, $dateTo])
                    ->orWhereBetween('date_fin', [$dateFrom, $dateTo])
                    ->orWhere(function ($q2) use ($dateFrom, $dateTo) {
                        $q2->whereNotNull('date_debut')
                            ->whereNotNull('date_fin')
                            ->where('date_debut', '<=', $dateTo)
                            ->where('date_fin', '>=', $dateFrom);
                    });
            });
        }

        return $query;
    }

    private function resolveSelectedRooms(Collection $rows, ?int $salleId): array
    {
        if (!empty($salleId)) {
            return [$salleId];
        }

        return $rows->pluck('salle_id')->unique()->values()->all();
    }

    /**
     * Determine les bornes d'horaires à afficher (slots horaires d'1 heure).
     *
     * @return array{hoursLabels: array<int,string>, hours: array<int,int>}
     */
    private function computeTimeBounds(Collection $rows): array
    {
        $minHour = PHP_INT_MAX;
        $maxHourExclusive = 0;

        foreach ($rows as $r) {
            $startMin = $this->timeToMinutes($r->heure_debut);
            $endMin = $this->timeToMinutes($r->heure_fin);
            if ($endMin <= $startMin) {
                continue;
            }

            $minHour = min($minHour, intdiv($startMin, 60));
            // ceil(endMin/60) => exclusive upper bound
            $maxHourExclusive = max($maxHourExclusive, intdiv($endMin + 59, 60));
        }

        if ($minHour === PHP_INT_MAX || $maxHourExclusive <= $minHour) {
            return ['hoursLabels' => [], 'hours' => []];
        }

        $slotCount = $maxHourExclusive - $minHour;
        $maxSlotsAllowed = 14;
        if ($slotCount > $maxSlotsAllowed) {
            $maxHourExclusive = $minHour + $maxSlotsAllowed;
        }

        $hours = range($minHour, $maxHourExclusive - 1);
        $hoursLabels = array_map(fn ($h) => sprintf('%02d:00', $h), $hours);

        return ['hoursLabels' => $hoursLabels, 'hours' => $hours];
    }

    private function timeToMinutes($time): int
    {
        if (empty($time)) {
            return 0;
        }

        $s = trim((string) $time);
        // HH:MM:SS ou HH:MM
        if (preg_match('/^(\\d{1,2}):(\\d{2})(?::(\\d{2}))?$/', $s, $m) !== 1) {
            return 0;
        }

        $h = (int) $m[1];
        $mm = (int) $m[2];
        // Ignore secondes
        return $h * 60 + $mm;
    }

    private function calculateOccupation(Collection $rows, array $days, array $hours, array $selectedSalleIds): array
    {
        $roomsCount = max(1, count($selectedSalleIds));
        $rangeStart = min($hours) * 60;
        $rangeEndExclusive = (max($hours) + 1) * 60;

        // Minutes agrégées par cellule (jour x slot heure) sur l'ensemble des salles sélectionnées
        $minutesCellTotal = [];
        foreach ($days as $d) {
            $minutesCellTotal[$d] = array_fill_keys($hours, 0);
        }

        // Minutes agrégées par salle (pour l'histogramme)
        $minutesBySalle = [];
        foreach ($selectedSalleIds as $sid) {
            $minutesBySalle[$sid] = 0;
        }

        $totalMinutes = 0;

        // Minutes par type (comparatif)
        $minutesByType = [
            'cours' => 0,
            'td' => 0,
            'tp' => 0,
        ];

        foreach ($rows as $r) {
            $salleId = (int) $r->salle_id;
            if (!isset($minutesBySalle[$salleId])) {
                // quand salle_id filtre = null, mais on garde sélection sur distinct
                continue;
            }

            $jour = $r->jour;
            if (!isset($minutesCellTotal[$jour])) {
                continue;
            }

            $startMin = $this->timeToMinutes($r->heure_debut);
            $endMin = $this->timeToMinutes($r->heure_fin);
            if ($endMin <= $startMin) {
                continue;
            }

            $type = (string) $r->type_seance;
            if (isset($minutesByType[$type])) {
                // On coupe aux bornes d'affichage (sinon on compare des minutes "invisibles" hors heatmap)
                $typeMinutesOverlap = max(0, min($endMin, $rangeEndExclusive) - max($startMin, $rangeStart));
                $minutesByType[$type] += $typeMinutesOverlap;
            }

            // Ajouter les minutes d'occupation par slot horaire (superposition)
            foreach ($hours as $hour) {
                $slotStart = $hour * 60;
                $slotEnd = ($hour + 1) * 60;

                $overlap = max(0, min($endMin, $slotEnd) - max($startMin, $slotStart));
                if ($overlap <= 0) {
                    continue;
                }

                $minutesCellTotal[$jour][$hour] += $overlap;
                $minutesBySalle[$salleId] += $overlap;
                $totalMinutes += $overlap;
            }
        }

        $hoursCount = count($hours);
        $daysCount = count($days);
        $possibleMinutesPerRoom = $daysCount * $hoursCount * 60;
        $possibleMinutesOverall = $roomsCount * $possibleMinutesPerRoom;
        $avgOccupationPct = $possibleMinutesOverall > 0 ? ($totalMinutes / $possibleMinutesOverall) * 100 : 0;

        // HeatmapZ : matrice [jour][hour] -> taux 0..100
        $heatmapZ = [];
        foreach ($days as $d) {
            $row = [];
            foreach ($hours as $hour) {
                $minutesCell = $minutesCellTotal[$d][$hour] ?? 0;
                $cellPossible = $roomsCount * 60; // 1h * nombre salles
                $pct = $cellPossible > 0 ? ($minutesCell / $cellPossible) * 100 : 0;
                $row[] = min(100, round($pct, 2));
            }
            $heatmapZ[] = $row;
        }

        // Occupation moyenne par salle (histogramme)
        $roomRates = [];
        foreach ($minutesBySalle as $sid => $minutesSalle) {
            $rate = $possibleMinutesPerRoom > 0 ? ($minutesSalle / $possibleMinutesPerRoom) * 100 : 0;
            $roomRates[$sid] = $rate;
        }

        $sallesById = Salle::whereIn('id', array_keys($minutesBySalle))
            ->get(['id', 'nom'])
            ->keyBy('id');

        arsort($roomRates);
        $top = array_slice($roomRates, 0, 10, true);

        $roomBar = [
            'labels' => array_map(fn ($sid) => ($sallesById[$sid]->nom ?? ('Salle ' . $sid)), array_keys($top)),
            'rates' => array_values($top),
        ];

        // Occupation moyenne par jour (comparatif)
        $dayRates = [];
        foreach ($days as $d) {
            $minutesDay = array_sum(array_values($minutesCellTotal[$d] ?? []));
            $cellPossible = $roomsCount * $hoursCount * 60;
            $rate = $cellPossible > 0 ? ($minutesDay / $cellPossible) * 100 : 0;
            $dayRates[$d] = $rate;
        }
        $dayBar = [
            'labels' => array_keys($dayRates),
            'rates' => array_values($dayRates),
        ];

        // Occupation par type (comparatif)
        $typePossible = $possibleMinutesOverall; // même possible global
        $typeRates = [];
        foreach (['cours', 'td', 'tp'] as $t) {
            $rate = $typePossible > 0 ? ($minutesByType[$t] / $typePossible) * 100 : 0;
            $typeRates[$t] = $rate;
        }

        $typeLabels = [
            'cours' => 'Cours',
            'td' => 'TD',
            'tp' => 'TP',
        ];

        $typeBar = [
            'labels' => array_map(fn ($t) => $typeLabels[$t] ?? $t, array_keys($typeRates)),
            'rates' => array_values($typeRates),
        ];

        return [
            'heatmapZ' => $heatmapZ,
            'roomBar' => $roomBar,
            'dayBar' => $dayBar,
            'typeBar' => $typeBar,
            'totalMinutes' => $totalMinutes,
            'avgOccupationPct' => $avgOccupationPct,
        ];
    }

    private function buildRoomHeatmap(Collection $rows, array $selectedSalleIds, array $days, array $hours): array
    {
        $roomNames = [];
        $minutesByRoomDay = [];
        foreach ($selectedSalleIds as $sid) {
            $roomNames[$sid] = null;
            foreach ($days as $day) {
                $minutesByRoomDay[$sid][$day] = 0;
            }
        }

        $defaultLabels = [];
        foreach ($rows as $row) {
            $sid = (int) $row->salle_id;
            if (!isset($minutesByRoomDay[$sid])) {
                continue;
            }
            $day = $row->jour;
            if (!isset($minutesByRoomDay[$sid][$day])) {
                continue;
            }
            $roomNames[$sid] = $row->salle?->nom ?? 'Salle ' . $sid;
            $start = max($this->timeToMinutes($row->heure_debut), min($hours) * 60);
            $end = min($this->timeToMinutes($row->heure_fin), (max($hours) + 1) * 60);
            if ($end <= $start) {
                continue;
            }
            $minutesByRoomDay[$sid][$day] += $end - $start;
        }

        $labels = [];
        $heatmapZ = [];
        $possibleMinutes = max(1, count($hours) * 60);
        foreach ($minutesByRoomDay as $sid => $dayData) {
            $labels[] = $roomNames[$sid] ?? ('Salle ' . $sid);
            $row = [];
            foreach ($days as $day) {
                $row[] = round(min(100, ($dayData[$day] / $possibleMinutes) * 100), 2);
            }
            $heatmapZ[] = $row;
        }

        return [
            'heatmapZ' => $heatmapZ,
            'labels' => $labels,
            'days' => array_map(fn ($d) => ucfirst($d), $days),
        ];
    }

    private function buildGanttTimeline(Collection $rows): array
    {
        $labels = [];
        $starts = [];
        $ends = [];
        $rooms = [];
        $colors = [];
        $palette = ['#2563eb', '#059669', '#d97706', '#b91c1c', '#6d28d9', '#0f766e'];

        foreach ($rows as $index => $row) {
            $roomLabel = $row->salle?->nom ?? 'Salle ' . $row->salle_id;
            $courseLabel = $row->cours?->nom ?? 'Cours ' . $row->cours_id;
            $labels[] = sprintf('%s · %s · %s', $roomLabel, $courseLabel, ucfirst($row->type_seance));
            $rooms[] = $roomLabel;
            $startDate = $row->date_debut?->format('Y-m-d') ?? $this->mapDayToDate($row->jour);
            $starts[] = trim($startDate . ' ' . $this->ensureTimeString($row->heure_debut));
            $ends[] = trim($startDate . ' ' . $this->ensureTimeString($row->heure_fin));
            $colors[] = $palette[$index % count($palette)];
        }

        return [
            'labels' => $labels,
            'starts' => $starts,
            'ends' => $ends,
            'rooms' => $rooms,
            'colors' => $colors,
        ];
    }

    private function buildCourseScatter(Collection $rows): array
    {
        $stats = [];
        foreach ($rows as $row) {
            $cid = $row->cours_id;
            if (!isset($stats[$cid])) {
                $stats[$cid] = [
                    'label' => $row->cours?->nom ?? ('Cours ' . $cid),
                    'sessions' => 0,
                    'minutes' => 0,
                ];
            }
            $start = $this->timeToMinutes($row->heure_debut);
            $end = $this->timeToMinutes($row->heure_fin);
            if ($end <= $start) {
                continue;
            }
            $stats[$cid]['sessions'] += 1;
            $stats[$cid]['minutes'] += $end - $start;
        }

        uasort($stats, fn ($a, $b) => $b['minutes'] <=> $a['minutes']);
        $labels = [];
        $sessions = [];
        $hours = [];
        foreach (array_slice($stats, 0, 25) as $item) {
            $labels[] = $item['label'];
            $sessions[] = $item['sessions'];
            $hours[] = round($item['minutes'] / 60, 2);
        }

        return [
            'labels' => $labels,
            'sessions' => $sessions,
            'hours' => $hours,
        ];
    }

    private function buildTypePie(Collection $rows): array
    {
        $counts = ['Cours' => 0, 'TD' => 0, 'TP' => 0];
        foreach ($rows as $row) {
            $type = strtolower((string) $row->type_seance);
            if ($type === 'td') {
                $counts['TD'] += 1;
            } elseif ($type === 'tp') {
                $counts['TP'] += 1;
            } else {
                $counts['Cours'] += 1;
            }
        }

        return [
            'labels' => array_keys($counts),
            'values' => array_values($counts),
        ];
    }

    private function detectConflicts(Collection $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $key = sprintf('%s|%s', $row->salle_id, $row->jour);
            $groups[$key][] = $row;
        }

        $conflicts = [];
        foreach ($groups as $items) {
            usort($items, fn ($a, $b) => $this->timeToMinutes($a->heure_debut) <=> $this->timeToMinutes($b->heure_debut));
            for ($i = 1; $i < count($items); $i++) {
                $prev = $items[$i - 1];
                $current = $items[$i];
                $prevEnd = $this->timeToMinutes($prev->heure_fin);
                $currentStart = $this->timeToMinutes($current->heure_debut);

                if ($currentStart < $prevEnd) {
                    $overlap = max(0, $prevEnd - $currentStart);
                    $conflicts[] = [
                        'room' => $current->salle?->nom ?? 'Salle ' . $current->salle_id,
                        'day' => ucfirst($current->jour),
                        'first' => sprintf('%s (%s-%s)', $prev->cours?->nom ?? 'Cours ' . $prev->cours_id, $prev->heure_debut, $prev->heure_fin),
                        'second' => sprintf('%s (%s-%s)', $current->cours?->nom ?? 'Cours ' . $current->cours_id, $current->heure_debut, $current->heure_fin),
                        'overlapMinutes' => $overlap,
                    ];
                }
            }
        }

        return array_slice($conflicts, 0, 20);
    }

    private function mapDayToDate(string $jour): string
    {
        $map = [
            'lundi' => '2026-01-12',
            'mardi' => '2026-01-13',
            'mercredi' => '2026-01-14',
            'jeudi' => '2026-01-15',
            'vendredi' => '2026-01-16',
            'samedi' => '2026-01-17',
            'dimanche' => '2026-01-18',
        ];

        return $map[strtolower($jour)] ?? '2026-01-12';
    }

    private function ensureTimeString($time): string
    {
        $value = trim((string) $time);
        if (preg_match('/^\d{1,2}:\d{2}$/', $value)) {
            return $value . ':00';
        }
        if (preg_match('/^\d{1,2}:\d{2}:\d{2}$/', $value)) {
            return $value;
        }

        return '00:00';
    }
}

