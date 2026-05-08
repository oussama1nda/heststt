@extends('layouts.dashboard')

@section('title', 'Analyse des Données')
@section('page-title', 'Analyse des Données')

@section('content')
<div class="space-y-6">
    <!-- Header / Résumé -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
        <div class="flex flex-col gap-6 md:flex-row md:items-center md:justify-between">
            <div>
                <h2 class="text-xl font-bold text-gray-900">Pilotage planning & occupation</h2>
                <p class="text-sm text-gray-600 mt-1">
                    Tableau de bord basé sur les créneaux réels de l’emploi du temps. Des indicateurs clairs, une détection de conflits et des vues actionnables.
                </p>
            </div>
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                <div class="bg-slate-50 rounded-2xl p-4 shadow-sm border border-slate-200">
                    <p class="text-xs text-slate-500">Salles affichées</p>
                    <p class="text-2xl font-bold text-slate-900">{{ $summary['roomsCount'] ?? 0 }}</p>
                </div>
                <div class="bg-slate-50 rounded-2xl p-4 shadow-sm border border-slate-200">
                    <p class="text-xs text-slate-500">Heures planifiées</p>
                    <p class="text-2xl font-bold text-slate-900">{{ $summary['scheduledHours'] ?? 0 }}</p>
                </div>
                <div class="bg-slate-50 rounded-2xl p-4 shadow-sm border border-slate-200">
                    <p class="text-xs text-slate-500">Conflits détectés</p>
                    <p class="text-2xl font-bold text-slate-900">{{ $summary['conflictsCount'] ?? 0 }}</p>
                </div>
                <div class="bg-slate-50 rounded-2xl p-4 shadow-sm border border-slate-200">
                    <p class="text-xs text-slate-500">Occupation moyenne</p>
                    <p class="text-2xl font-bold text-slate-900">{{ $summary['avgOccupationPct'] ?? 0 }}%</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Filtres -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
        <form method="GET" action="{{ route('admin.analyse_donnees') }}" class="space-y-5">
            <div class="grid grid-cols-1 xl:grid-cols-6 gap-4">
                <div>
                    <label class="text-sm font-medium text-gray-700">Salle</label>
                    <select name="salle_id" class="mt-2 w-full border-gray-300 rounded-lg px-3 py-2 bg-white">
                        <option value="" {{ empty($salleId) ? 'selected' : '' }}>Toutes</option>
                        @foreach($salles as $salle)
                            <option value="{{ $salle->id }}" {{ (!empty($salleId) && (int)$salleId === (int)$salle->id) ? 'selected' : '' }}>
                                {{ $salle->nom }} ({{ $salle->capacite }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-700">Cours</label>
                    <select name="cours_id" class="mt-2 w-full border-gray-300 rounded-lg px-3 py-2 bg-white">
                        <option value="" {{ empty($coursId) ? 'selected' : '' }}>Tous</option>
                        @foreach($cours as $item)
                            <option value="{{ $item->id }}" {{ (!empty($coursId) && (int)$coursId === (int)$item->id) ? 'selected' : '' }}>
                                {{ $item->nom }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-700">Groupe</label>
                    <select name="groupe_id" class="mt-2 w-full border-gray-300 rounded-lg px-3 py-2 bg-white">
                        <option value="" {{ empty($groupeId) ? 'selected' : '' }}>Tous</option>
                        @foreach($groupes as $item)
                            <option value="{{ $item->id }}" {{ (!empty($groupeId) && (int)$groupeId === (int)$item->id) ? 'selected' : '' }}>
                                {{ $item->nom }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-700">Type</label>
                    <select name="type_seance" class="mt-2 w-full border-gray-300 rounded-lg px-3 py-2 bg-white">
                        <option value="" {{ empty($typeSeance) ? 'selected' : '' }}>Tous</option>
                        <option value="cours" {{ ($typeSeance ?? '') === 'cours' ? 'selected' : '' }}>Cours</option>
                        <option value="td" {{ ($typeSeance ?? '') === 'td' ? 'selected' : '' }}>TD</option>
                        <option value="tp" {{ ($typeSeance ?? '') === 'tp' ? 'selected' : '' }}>TP</option>
                    </select>
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-700">Date début</label>
                    <input type="date" name="date_from" value="{{ $dateFrom ?? '' }}" class="mt-2 w-full border-gray-300 rounded-lg px-3 py-2 bg-white">
                </div>
                <div>
                    <label class="text-sm font-medium text-gray-700">Date fin</label>
                    <input type="date" name="date_to" value="{{ $dateTo ?? '' }}" class="mt-2 w-full border-gray-300 rounded-lg px-3 py-2 bg-white">
                </div>
            </div>

            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex gap-3 flex-wrap">
                    <button type="submit" class="bg-hestim-blue text-white px-4 py-2 rounded-lg font-semibold hover:bg-blue-800 transition">
                        Appliquer les filtres
                    </button>
                    <button type="submit" formmethod="GET" formaction="{{ route('admin.analyse_donnees.export_csv') }}"
                        class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-hestim-blue text-hestim-blue font-semibold bg-white hover:bg-blue-50 transition">
                        Télécharger TSV
                    </button>
                    <a href="{{ route('admin.analyse_donnees') }}" class="px-4 py-2 rounded-lg border border-gray-300 font-semibold text-gray-700 bg-white hover:bg-gray-50 transition">
                        Réinitialiser
                    </a>
                </div>
                <p class="text-xs text-gray-500">Filtres dynamiques pour explorer les salles, les cours, les groupes et les types de séances.</p>
            </div>
        </form>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
            <div class="flex items-center justify-between gap-4 mb-4 flex-wrap">
                <div>
                    <h3 class="text-lg font-bold text-gray-900">Diagramme de Gantt du planning</h3>
                    <p class="text-sm text-gray-600 mt-1">Vue du planning par salle et créneau horaire.</p>
                </div>
            </div>
            <div id="ganttChart" style="width:100%; height:540px;"></div>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
            <div class="flex items-center justify-between gap-4 mb-4 flex-wrap">
                <div>
                    <h3 class="text-lg font-bold text-gray-900">Heatmap d’occupation des salles</h3>
                    <p class="text-sm text-gray-600 mt-1">Présente la charge par salle et par jour sur la période.</p>
                </div>
            </div>
            <div id="roomHeatmapChart" style="width:100%; height:540px;"></div>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
            <h3 class="text-lg font-bold text-gray-900 mb-3">Top salles</h3>
            <p class="text-sm text-gray-600 mb-4">Taux d’occupation par salle sur la période filtrée.</p>
            <div id="roomBarChart" style="width:100%; height:320px;"></div>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
            <h3 class="text-lg font-bold text-gray-900 mb-3">Suivi des cours</h3>
            <p class="text-sm text-gray-600 mb-4">Nuage de points des cours selon nombre de sessions et durée totale.</p>
            <div id="courseScatterChart" style="width:100%; height:320px;"></div>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
            <h3 class="text-lg font-bold text-gray-900 mb-3">Répartition des types de séance</h3>
            <p class="text-sm text-gray-600 mb-4">Part relative de Cours / TD / TP sur le planning.</p>
            <div id="typePieChart" style="width:100%; height:320px;"></div>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
        <div class="flex items-center justify-between gap-4 mb-4 flex-wrap">
            <div>
                <h3 class="text-lg font-bold text-gray-900">Détection de conflits</h3>
                <p class="text-sm text-gray-600 mt-1">Conflits potentiels détectés dans le même créneau, même salle.</p>
            </div>
        </div>
        @if(!empty($conflicts) && count($conflicts) > 0)
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm text-gray-700">
                    <thead class="bg-slate-50 text-slate-900">
                        <tr>
                            <th class="px-4 py-3">Salle</th>
                            <th class="px-4 py-3">Jour</th>
                            <th class="px-4 py-3">Créneau 1</th>
                            <th class="px-4 py-3">Créneau 2</th>
                            <th class="px-4 py-3">Chevauchement</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @foreach($conflicts as $conflict)
                        <tr>
                            <td class="px-4 py-3">{{ $conflict['room'] }}</td>
                            <td class="px-4 py-3">{{ $conflict['day'] }}</td>
                            <td class="px-4 py-3">{{ $conflict['first'] }}</td>
                            <td class="px-4 py-3">{{ $conflict['second'] }}</td>
                            <td class="px-4 py-3">{{ $conflict['overlapMinutes'] }} min</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="text-sm text-gray-500">Aucun conflit détecté pour les filtres actuels.</p>
        @endif
    </div>
</div>

<!-- Plotly -->
<style>
    #ganttChart *,
    #roomHeatmapChart *,
    #roomBarChart *,
    #courseScatterChart *,
    #typePieChart * {
        transition: none !important;
    }
</style>
<script src="https://cdn.plot.ly/plotly-2.27.0.min.js"></script>

<script>
    (function () {
        const gantt = @json($gantt);
        const roomHeatmapLabels = @json($roomHeatmapLabels);
        const roomHeatmapDays = @json($roomHeatmapDays);
        const roomHeatmapZ = @json($roomHeatmapZ);
        const topRoomLabels = @json($topRooms['labels']);
        const topRoomRates = @json($topRooms['rates']);
        const courseLabels = @json($courseScatter['labels']);
        const courseSessions = @json($courseScatter['sessions']);
        const courseHours = @json($courseScatter['hours']);
        const typePieLabels = @json($typePie['labels']);
        const typePieValues = @json($typePie['values']);

        // Gantt timeline
        const ganttData = [{
            type: 'timeline',
            x: gantt.starts.map((start, index) => [start, gantt.ends[index]]),
            y: gantt.rooms,
            text: gantt.labels,
            hovertemplate: '%{y}<br>%{text}<br>%{x[0]} → %{x[1]}<extra></extra>',
            marker: { color: gantt.colors, line: { width: 1, color: '#475569' } },
        }];

        const ganttLayout = {
            margin: {l: 140, r: 20, t: 20, b: 60},
            height: 540,
            paper_bgcolor: 'rgba(0,0,0,0)',
            plot_bgcolor: 'rgba(0,0,0,0)',
            xaxis: { type: 'date', title: 'Heure de début / fin' },
            yaxis: { title: 'Salle', automargin: true },
        };

        if (document.getElementById('ganttChart')) {
            Plotly.newPlot('ganttChart', ganttData, ganttLayout, {displayModeBar: false, responsive: true});
        }

        // Room heatmap
        const roomHeatmapData = [{
            x: roomHeatmapDays,
            y: roomHeatmapLabels,
            z: roomHeatmapZ,
            type: 'heatmap',
            colorscale: 'YlOrRd',
            zmin: 0,
            zmax: 100,
            hovertemplate: '%{y}<br>%{x}<br>Occupation: %{z:.1f}%<extra></extra>'
        }];

        const roomHeatmapLayout = {
            margin: {l: 120, r: 20, t: 20, b: 60},
            paper_bgcolor: 'rgba(0,0,0,0)',
            plot_bgcolor: 'rgba(0,0,0,0)',
            xaxis: { title: 'Jour' },
            yaxis: { title: 'Salle', automargin: true },
        };

        if (document.getElementById('roomHeatmapChart')) {
            Plotly.newPlot('roomHeatmapChart', roomHeatmapData, roomHeatmapLayout, {displayModeBar: false, responsive: true});
        }

        // Top rooms bar
        const roomBarData = [{
            x: topRoomLabels,
            y: topRoomRates,
            type: 'bar',
            marker: { color: topRoomRates, colorscale: 'Blues' },
            hovertemplate: '%{x}<br>Occupation: %{y:.1f}%<extra></extra>'
        }];

        const roomBarLayout = {
            margin: {l: 70, r: 20, t: 20, b: 70},
            paper_bgcolor: 'rgba(0,0,0,0)',
            plot_bgcolor: 'rgba(0,0,0,0)',
            xaxis: { tickangle: -45, title: 'Salle' },
            yaxis: { title: 'Occupation (%)' },
        };
        if (document.getElementById('roomBarChart')) {
            Plotly.newPlot('roomBarChart', roomBarData, roomBarLayout, {displayModeBar: false, responsive: true});
        }

        // Course scatter
        const courseScatterData = [{
            x: courseSessions,
            y: courseHours,
            mode: 'markers',
            type: 'scatter',
            text: courseLabels,
            marker: { size: courseHours.map(h => Math.max(10, h * 2)), color: courseHours, colorscale: 'Viridis', opacity: 0.8 },
            hovertemplate: '%{text}<br>Sessions: %{x}<br>Heures: %{y:.1f}<extra></extra>'
        }];

        const courseScatterLayout = {
            margin: {l: 70, r: 20, t: 20, b: 70},
            paper_bgcolor: 'rgba(0,0,0,0)',
            plot_bgcolor: 'rgba(0,0,0,0)',
            xaxis: { title: 'Nombre de sessions' },
            yaxis: { title: 'Heures totales' },
        };
        if (document.getElementById('courseScatterChart')) {
            Plotly.newPlot('courseScatterChart', courseScatterData, courseScatterLayout, {displayModeBar: false, responsive: true});
        }

        // Type pie chart
        const typePieData = [{
            labels: typePieLabels,
            values: typePieValues,
            type: 'pie',
            textinfo: 'label+percent',
            hovertemplate: '%{label}: %{value} séances<extra></extra>',
        }];

        const typePieLayout = {
            margin: {l: 20, r: 20, t: 20, b: 20},
            paper_bgcolor: 'rgba(0,0,0,0)',
        };
        if (document.getElementById('typePieChart')) {
            Plotly.newPlot('typePieChart', typePieData, typePieLayout, {displayModeBar: false, responsive: true});
        }
    })();
</script>
@endsection

