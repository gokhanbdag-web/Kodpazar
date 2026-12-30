"""CI-only TLS transport; the loopback PHP router is inaccessible externally."""
import http.client
import http.server
import ssl
import sys

class Handler(http.server.BaseHTTPRequestHandler):
    def forward(self):
        backend = http.client.HTTPConnection("127.0.0.1", 8142, timeout=15)
        try:
            size = int(self.headers.get("Content-Length", "0"))
            if size > 1048576:
                self.send_error(413)
                return
            headers = {k: v for k, v in self.headers.items() if k.lower() not in ("connection", "transfer-encoding")}
            backend.request(self.command, self.path, body=self.rfile.read(size) if size else None, headers=headers)
            response = backend.getresponse()
            data = response.read()
            self.send_response(response.status)
            for key, value in response.getheaders():
                if key.lower() not in ("connection", "transfer-encoding", "content-length", "server", "date"):
                    self.send_header(key, value)
            self.send_header("Content-Length", str(len(data)))
            self.end_headers()
            if self.command != "HEAD":
                self.wfile.write(data)
        finally:
            backend.close()
    do_GET = do_POST = do_HEAD = forward

server = http.server.ThreadingHTTPServer(("127.0.0.1", 8143), Handler)
context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
context.minimum_version = ssl.TLSVersion.TLSv1_2
context.load_cert_chain(sys.argv[1], sys.argv[2])
server.socket = context.wrap_socket(server.socket, server_side=True)
server.serve_forever()
