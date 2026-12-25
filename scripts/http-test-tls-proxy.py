import os
import ssl
import socket
import socketserver
import select

assert os.environ.get("CI") == "true"
assert os.environ.get("MVD_SYNTHETIC_TEST_ONLY") == "yes"
directory = os.environ["MVD_TEST_DELIVERY_DIR"]
context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
context.load_cert_chain(directory + "/cert.pem", directory + "/key.pem")

class Proxy(socketserver.BaseRequestHandler):
    def handle(self):
        try:
            with context.wrap_socket(self.request, server_side=True) as client:
                with socket.create_connection(("127.0.0.1", 8089), timeout=15) as upstream:
                    while True:
                        ready, _, _ = select.select([client, upstream], [], [], 30)
                        if not ready:
                            return
                        for source in ready:
                            data = source.recv(65536)
                            if not data:
                                if source is upstream:
                                    client.settimeout(2)
                                    try:
                                        client.unwrap().close()
                                    except OSError:
                                        pass
                                return
                            (upstream if source is client else client).sendall(data)
        except (OSError, ssl.SSLError):
            return

class Server(socketserver.ThreadingTCPServer):
    allow_reuse_address = True
    daemon_threads = True

with Server(("127.0.0.1", 8443), Proxy) as server:
    server.serve_forever()
