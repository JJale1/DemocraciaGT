import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'app.dart';
import 'core/providers/core_providers.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();

  // SharedPreferences se resuelve antes del primer frame: la sesión y la caché
  // offline están disponibles de inmediato (arranque sin parpadeos).
  // Formato de fechas en español (es_GT) para las reseñas.
  await initializeDateFormatting('es_GT');

  final SharedPreferences prefs = await SharedPreferences.getInstance();

  runApp(
    ProviderScope(
      overrides: [sharedPreferencesProvider.overrideWithValue(prefs)],
      child: const DemocraciaApp(),
    ),
  );
}

