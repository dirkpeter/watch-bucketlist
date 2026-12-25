// Placeholder screen of work package 1: shows that app and API are up.
// Login, list and settings follow with their work packages (wiki "Arbeitspakete").

import { useEffect, useState } from 'preact/hooks';
import { api, ApiError } from './api';

type Health = {
  status: string;
  version: string;
  database?: string;
  tmdb?: string;
};

export function App() {
  const [health, setHealth] = useState<Health | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    api<Health>('GET', '/health')
      .then(setHealth)
      .catch((e: unknown) => setError(e instanceof ApiError ? e.message : 'Der Server antwortet nicht.'));
  }, []);

  return (
    <main class="placeholder">
      <h1 class="placeholder__title">Flimmer</h1>
      <p class="placeholder__lead">Hier entsteht eure gemeinsame Merkliste für Filme und Serien.</p>
      <p class="placeholder__status" role="status">
        {error ?? (health ? statusText(health) : 'Verbinde mit dem Server …')}
      </p>
      <p class="placeholder__build">Version {__BUILD_ID__}</p>
    </main>
  );
}

function statusText(health: Health): string {
  switch (health.status) {
    case 'ok':
      return health.tmdb === 'configured' ? 'Server und Datenbank laufen.' : 'Server und Datenbank laufen, TMDB-Token fehlt noch.';
    case 'migrations_pending':
      return 'Server läuft, Datenbank-Migrationen stehen aus.';
    case 'not_set_up':
      return 'Server läuft, Einrichtung (setup.php) steht aus.';
    default:
      return 'Server erreichbar, die Datenbank antwortet nicht.';
  }
}
