"""Deliberately injected ML responses for conflict-handling tests, not model evaluation."""
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
runtime = json.loads((ROOT / 'storage/app/classification-recovery-runtime.json').read_text(encoding='utf-8'))
assert runtime['environment']['APP_ENV'] == 'testing'

class Handler(BaseHTTPRequestHandler):
    def log_message(self, *args):
        pass

    def do_POST(self):
        if self.path != '/predict' or self.headers.get('X-ML-API-Key') != runtime['environment']['ML_API_TOKEN']:
            self.send_error(403)
            return
        payload = json.loads(self.rfile.read(int(self.headers.get('Content-Length', '0'))))
        # One specific synthetic correction deliberately exercises service unavailability.
        if payload.get('reading_score') == 95:
            self.send_error(503, 'Controlled unavailable response')
            return
        response = json.dumps({'prediction': 'Independent', 'confidence': .91,
                               'model_name': 'controlled_browser_fixture'}).encode()
        self.send_response(200)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(response)))
        self.end_headers()
        self.wfile.write(response)

ThreadingHTTPServer(('127.0.0.1', 8099), Handler).serve_forever()
