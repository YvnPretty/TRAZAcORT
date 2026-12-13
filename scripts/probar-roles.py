"""Prueba HTTP de los seis roles; solo contra un Docker local y vacío."""
import http.cookiejar
import json
import os
from datetime import date
from urllib.error import HTTPError
from urllib.request import HTTPCookieProcessor, Request, build_opener

BASE = 'http://127.0.0.1:18994/api'
ROLE_PASSWORD = os.environ['QA_ROLE_PASSWORD']


class Session:
    def __init__(self, email, password, role):
        self.http = build_opener(HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.csrf = ''
        self.csrf = self.get('/session')['csrf']
        user = self.send('POST', '/session', {'email': email, 'password': password})['user']
        assert user['role'] == role
    def send(self, method, route, data=None, status=200):
        headers = {'Accept': 'application/json', 'X-CSRF-TOKEN': self.csrf}
        body = None if data is None else json.dumps(data).encode()
        if body is not None:
            headers['Content-Type'] = 'application/json'
        request = Request(BASE + route, data=body, headers=headers, method=method)
        try:
            response = self.http.open(request, timeout=15)
        except HTTPError as failure:
            response = failure
        with response:
            value = json.load(response)
            assert response.status == status, (method, route, response.status, value)
            if 'csrf' in value:
                self.csrf = value['csrf']
            return value
    def get(self, route, status=200):
        return self.send('GET', route, status=status)
def contacts(admin):
    return [admin.send('POST', '/customers', {'name': name, 'phone': '5550100200'}, 201)['id']
            for name in ['Empresa QA', 'Empresa ajena QA']]
def project(gestor, name, customer):
    return gestor.send('POST', '/projects', {'name': name, 'customer_id': customer, 'status': 'active'}, 201)['id']
def movement(gestor, path, kind, amount, currency, **extra):
    return gestor.send('POST', path+'/movements', {'kind': kind, 'currency': currency,
                        'amount': amount, 'concept': 'Prueba QA', 'occurred_on': date.today().isoformat(), **extra}, 201)
def run():
    admin = Session('admin@trazacost.local', os.environ['QA_ADMIN_PASSWORD'], 'administrador')
    assert admin.get('/projects') == [] and admin.get('/customers') == [], 'Usa una base QA vacía.'
    own, other = contacts(admin)
    sessions, users = {}, {}
    roles = ('gestor', 'cliente', 'colaborador', 'usuario', 'auditor')
    for role in roles:
        email = role + '@trazacost.qa'
        users[role] = admin.send('POST', '/users', {'name': role.title()+' QA', 'email': email,
            'password': ROLE_PASSWORD, 'role': role, 'customer_id': own}, 201)['id']
        sessions[role] = Session(email, ROLE_PASSWORD, role)
    gestor, client, member, user, audit = (sessions[role] for role in roles)
    first, second = project(gestor, 'Portal de Pedidos QA', own), project(gestor, 'Proyecto ajeno QA', other)
    staff, portal = f'/projects/{first}', f'/portal/projects/{first}'
    admin.send('POST', staff+'/team', {'user_id': users['colaborador']})
    admin.send('POST', staff+'/team', {'user_id': users['usuario']})
    gestor.get('/users', 403)
    movement(gestor, staff, 'cost', '500.00', 'MXN')
    movement(gestor, staff, 'invoice', '3500.00', 'MXN')
    movement(gestor, staff, 'payment', '100.00', 'USD', exchange_rate='18.000000')
    milestone = {'title': 'Primera entrega QA', 'status': 'active', 'planned_hours': 12}
    member.send('POST', portal+'/milestones', milestone, 201)
    member.send('POST', f'/portal/projects/{second}/milestones', milestone, 404)
    member.send('POST', staff+'/movements', {}, 403)
    member.get(staff+'/details', 403)
    assert [p["id"] for p in member.get("/portal/projects")["projects"]] == [first]
    user.send('POST', portal+'/milestones', milestone, 201)
    user.send('POST', f'/portal/projects/{second}/milestones', milestone, 404)
    user.send('POST', staff+'/movements', {}, 403)
    user.get(staff+'/details', 403)
    assert [p["id"] for p in user.get("/portal/projects")["projects"]] == [first]
    chat = user.send('POST', portal+'/messages', {'body': 'Nota de Usuario QA', 'visibility': 'internal'}, 201)
    assert chat['author_role'] == 'usuario'
    user.get(f'/portal/projects/{second}/messages', 404)
    assert 'totals' not in member.get(portal)
    assert [p['id'] for p in client.get('/portal/projects')['projects']] == [first]
    data = client.get(portal)
    assert data['totals']['balance'] == 170000 and 'cost' not in data['totals']
    assert {m['kind'] for m in data['movements']} == {'invoice', 'payment'}
    assert 'planned_hours' not in data['milestones'][0]
    client.get(f'/portal/projects/{second}', 404)
    client.get('/customers', 403)
    client.get(f'/audit/projects/{first}', 403)
    client.send('POST', portal+'/milestones', milestone, 403)
    report = audit.get(f'/audit/projects/{first}')
    assert any(e['action'] == 'movement.created' and e['after'].get('currency') == 'USD'
               and e['after']['mxn_cents'] == 180000 for e in report['events'])
    audit.send('POST', staff+'/movements', {}, 403)
    audit.get('/customers', 403)
    assert client.send('DELETE', '/session')['user'] is None
    client.get('/portal/projects', 401)
    print(f'6 perfiles verificados. Proyecto {first}. Pago 100 USD = 1,800 MXN; saldo 1,700 MXN.')
if __name__ == '__main__':
    run()
