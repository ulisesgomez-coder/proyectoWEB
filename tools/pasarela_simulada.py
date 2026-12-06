"""Pasarela local de práctica"""
from http.server import BaseHTTPRequestHandler, HTTPServer
from pathlib import Path
from datetime import datetime, timezone
from decimal import Decimal, InvalidOperation
import argparse
import hashlib
import hmac
import json
import re
import secrets
import sqlite3
from contextlib import closing


def crear_servidor(port=8091, directorio=None):
    carpeta = Path(directorio) if directorio else Path(__file__).resolve().parents[1] / 'storage/app/private/pasarela-simulada'
    carpeta.mkdir(parents=True, exist_ok=True)
    clave_archivo = carpeta / 'clave.txt'
    if not clave_archivo.exists():
        clave_archivo.write_text(secrets.token_hex(32), encoding='utf-8')
    clave = clave_archivo.read_text(encoding='utf-8').strip()
    db = carpeta / 'transacciones.sqlite'
    with closing(sqlite3.connect(db)) as conexion, conexion:
        conexion.execute('CREATE TABLE IF NOT EXISTS pagos (serie TEXT PRIMARY KEY, solicitud TEXT NOT NULL, respuesta TEXT NOT NULL)')

    class Handler(BaseHTTPRequestHandler):
        def log_message(self, *_):
            pass

        def responder(self, status, data):
            body = json.dumps(data, ensure_ascii=False).encode('utf-8')
            self.send_response(status)
            self.send_header('Content-Type', 'application/json; charset=utf-8')
            self.send_header('Content-Length', str(len(body)))
            self.end_headers()
            self.wfile.write(body)

        def do_GET(self):
            if self.path == '/salud':
                self.responder(200, {'servicio': 'HuertiCUT Simulada', 'simulado': True})
            else:
                self.responder(404, {'mensaje': 'Recurso inexistente.'})

        def do_POST(self):
            if self.path != '/pagos':
                return self.responder(404, {'mensaje': 'Recurso inexistente.'})
            if not hmac.compare_digest(self.headers.get('X-Simulador-Clave', ''), clave):
                return self.responder(401, {'mensaje': 'Cliente no autorizado.'})
            try:
                length = int(self.headers.get('Content-Length', '0'))
                if length < 1 or length > 8192:
                    raise ValueError()
                dato = json.loads(self.rfile.read(length))
                if set(dato) != {'serie', 'orden_id', 'monto', 'moneda', 'metodo', 'instrumento'}:
                    raise ValueError()
                if not re.fullmatch(r'TXN-[A-Z0-9]{26}', dato['serie']):
                    raise ValueError()
                if type(dato['orden_id']) is not int or dato['orden_id'] < 1:
                    raise ValueError()
                if not isinstance(dato['monto'], str) or not re.fullmatch(r'\d{1,10}\.\d{2}', dato['monto']) or Decimal(dato['monto']) <= 0:
                    raise ValueError()
                if dato['moneda'] != 'MXN' or dato['metodo'] not in ('tarjeta', 'transferencia') or dato['instrumento'] not in ('aprobacion', 'rechazo', 'sin_fondos'):
                    raise ValueError()
            except (ValueError, TypeError, KeyError, InvalidOperation):
                return self.responder(422, {'mensaje': 'Solicitud inválida.'})

            solicitud = json.dumps(dato, sort_keys=True)
            with closing(sqlite3.connect(db)) as conexion, conexion:
                conexion.execute('BEGIN IMMEDIATE')
                anterior = conexion.execute('SELECT solicitud, respuesta FROM pagos WHERE serie=?', (dato['serie'],)).fetchone()
                if anterior:
                    if anterior[0] != solicitud:
                        return self.responder(409, {'mensaje': 'La referencia ya pertenece a otra solicitud.'})
                    return self.responder(200, json.loads(anterior[1]))
                aprobado = dato['instrumento'] == 'aprobacion'
                codigo = 'aprobado' if aprobado else ('fondos_insuficientes' if dato['instrumento'] == 'sin_fondos' else 'rechazado')
                mensajes = {
                    'aprobado': 'Pago de prueba aprobado. No se realizó un cobro real.',
                    'fondos_insuficientes': 'Instrumento de prueba con fondos insuficientes. No se realizó ningún cobro.',
                    'rechazado': 'Pago de prueba rechazado por la pasarela. No se realizó ningún cobro.',
                }
                respuesta = {
                    'serie': dato['serie'], 'orden_id': dato['orden_id'], 'monto': dato['monto'],
                    'moneda': dato['moneda'], 'metodo': dato['metodo'],
                    'estado': 'aprobado' if aprobado else 'rechazado',
                    'referencia': 'SIM-' + hashlib.sha256(dato['serie'].encode()).hexdigest()[:32].upper(),
                    'codigo': codigo, 'mensaje': mensajes[codigo],
                    'pagado_en': datetime.now(timezone.utc).isoformat() if aprobado else None,
                }
                conexion.execute('INSERT INTO pagos VALUES (?, ?, ?)', (dato['serie'], solicitud, json.dumps(respuesta)))
            self.responder(200, respuesta)

    return HTTPServer(('127.0.0.1', port), Handler)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description='Pasarela local de pruebas, sin cobros reales.')
    parser.add_argument('--port', type=int, default=8091)
    parser.add_argument('--data-dir')
    argumentos = parser.parse_args()
    servidor = crear_servidor(argumentos.port, argumentos.data_dir)
    print(f'Pasarela SIMULADA en http://127.0.0.1:{servidor.server_port}. Sin dinero real. Ctrl+C para detener.', flush=True)
    try:
        servidor.serve_forever()
    except KeyboardInterrupt:
        pass
    finally:
        servidor.server_close()
