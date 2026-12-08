import json
import tempfile
import threading
import unittest
from pathlib import Path
from urllib.request import Request, urlopen
from urllib.error import HTTPError
from pasarela_simulada import crear_servidor


class PasarelaHTTPTest(unittest.TestCase):
    def setUp(self):
        self.carpeta = tempfile.TemporaryDirectory()
        self.servidor = crear_servidor(0, self.carpeta.name)
        self.hilo = threading.Thread(target=self.servidor.serve_forever, daemon=True)
        self.hilo.start()
        self.clave = (Path(self.carpeta.name) / 'clave.txt').read_text().strip()
        self.datos = dict(serie='TXN-' + 'A' * 26, orden_id=1, monto='51.00',
                          moneda='MXN', metodo='tarjeta', instrumento='aprobacion')

    def tearDown(self):
        self.servidor.shutdown()
        self.servidor.server_close()
        self.hilo.join()
        self.carpeta.cleanup()

    def enviar(self, clave=None):
        peticion = Request(f'http://127.0.0.1:{self.servidor.server_port}/pagos',
                           data=json.dumps(self.datos).encode(),
                           headers={'Content-Type': 'application/json',
                                    'X-Simulador-Clave': self.clave if clave is None else clave})
        try:
            respuesta = urlopen(peticion, timeout=3)
        except HTTPError as error:
            respuesta = error
        with respuesta:
            return respuesta.status, json.load(respuesta)

    def test_aprobacion_e_idempotencia(self):
        primero = self.enviar()
        self.assertEqual(primero[0], 200)
        self.assertEqual(primero[1]['estado'], 'aprobado')
        self.assertTrue(primero[1]['pagado_en'])
        self.assertEqual(primero, self.enviar())
        self.datos['monto'] = '52.00'
        self.assertEqual(self.enviar()[0], 409)

    def test_rechazo_y_fondos(self):
        for letra, instrumento, codigo in [('B', 'rechazo', 'rechazado'),
                                          ('C', 'sin_fondos', 'fondos_insuficientes')]:
            self.datos.update(serie='TXN-' + letra * 26, instrumento=instrumento)
            status, respuesta = self.enviar()
            self.assertEqual(status, 200)
            self.assertEqual(respuesta['codigo'], codigo)
            self.assertIsNone(respuesta['pagado_en'])

    def test_autenticacion(self):
        self.assertEqual(self.enviar('incorrecta')[0], 401)

    def test_monto_invalido(self):
        self.datos['monto'] = '-10.00'
        self.assertEqual(self.enviar()[0], 422)


if __name__ == '__main__':
    unittest.main()
