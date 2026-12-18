#!/usr/bin/env python3
"""Vul openapi.yaml aan met alle routes die nog niet gedocumenteerd zijn.

Bron van waarheid: routes/*.php ($router->get/post/...). Bestaande,
handgeschreven operaties blijven ongewijzigd; ontbrekende operaties
krijgen een gegenereerde beschrijving (tag, samenvatting op basis van
controller-actie, padparameters, standaardresponses). Draai dit script
na het toevoegen van routes; de test OpenApiCoverageTest bewaakt dat
elke route gedocumenteerd is.

Gebruik: python3 tools/generate_openapi.py
"""
import glob
import os
import re
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))

ACTION_SUMMARY = {
    'index': 'Lijst ophalen',
    'show': 'Detail ophalen',
    'store': 'Aanmaken',
    'update': 'Bijwerken',
    'destroy': 'Verwijderen',
    'delete': 'Verwijderen',
}

TAG_NAMES = {
    'auth': 'Authenticatie', 'customers': 'Klanten', 'vehicles': 'Voertuigen',
    'workorders': 'Werkorders', 'invoices': 'Facturen', 'stock': 'Voorraad',
    'suppliers': 'Leveranciers', 'orders': 'Bestellingen',
    'employees': 'Medewerkers', 'planning': 'Planning',
    'time-entries': 'Tijdregistratie', 'contracts': 'Contracten',
    'fleet': 'Vloot', 'cashbook': 'Kasboek', 'coda': 'CODA',
    'portal': 'Klantportaal', 'portal-admin': 'Klantportaal beheer',
    'settings': 'Instellingen', 'users': 'Gebruikers', 'backup': 'Backup',
    'restore': 'Backup', 'search': 'Zoeken', 'reports': 'Rapporten',
    'notifications': 'Notificaties', 'app-notifications': 'Notificaties',
    'automation': 'Automatisering', 'jobs': 'Automatisering',
    'google': 'Google Calendar', 'import': 'Import',
    'replacement-vehicles': 'Leenwagens', 'car-hotel': 'Car hotel',
    'garage-register': 'Garageregister', 'carpass': 'CarPass',
    'div': 'DIV', 'peppol': 'Peppol', 'sepay': 'Sepay',
    'webhooks': 'Webhooks', 'health': 'Health', 'statuses': 'Statussen',
    'migrations': 'Migraties', 'autocomplete': 'Autocomplete',
    'cross-reference': 'Cross-reference', 'email': 'E-mail',
    'invoice-lines': 'Facturen', 'workorder-lines': 'Werkorders',
    'workorder-revisions': 'Werkorders', 'workorder-costs': 'Werkorders',
}


def parse_routes():
    routes = []
    for path in sorted(glob.glob(os.path.join(ROOT, 'routes', '*.php'))):
        text = open(path).read()
        for m in re.finditer(
            r"\$router->(get|post|put|patch|delete)\('([^']+)',\s*'([^']+)'\)", text
        ):
            method, url, handler = m.groups()
            routes.append((method, url.replace('/api/v1', '', 1), handler))
    return routes


def documented_ops(yaml_text):
    """{(pad, methode)} die al in openapi.yaml staan."""
    ops = set()
    current = None
    in_paths = False
    for line in yaml_text.splitlines():
        if line.startswith('paths:'):
            in_paths = True
            continue
        if not in_paths:
            continue
        m = re.match(r'^  (/[^:]*):\s*$', line)
        if m:
            current = m.group(1)
            continue
        m = re.match(r'^    (get|post|put|patch|delete):\s*$', line)
        if m and current:
            ops.add((current, m.group(1)))
    return ops


def summary_for(handler, method, url):
    action = handler.split('@')[-1] if '@' in handler else ''
    if action in ACTION_SUMMARY:
        base = ACTION_SUMMARY[action]
    else:
        # camelCase actie -> leesbare woorden, bv. gdprErase -> Gdpr erase
        words = re.sub(r'(?<=[a-z])(?=[A-Z])', ' ', action).lower()
        base = words.capitalize() if words else method.upper()
    resource = url.strip('/').split('/')[0]
    return f'{base} ({resource})'


def operation_block(method, url, handler):
    resource = url.strip('/').split('/')[0] if url.strip('/') else ''
    tag = TAG_NAMES.get(resource, resource.replace('-', ' ').capitalize())
    lines = [
        f'    {method}:',
        f'      tags: [{tag}]',
        f'      summary: {summary_for(handler, method, url)}',
        f'      operationId: {handler.replace("@", "_")}_{method}',
    ]
    params = re.findall(r'\{(\w+)\}', url)
    if params or (method == 'get' and not params):
        lines.append('      parameters:')
        for p in params:
            ptype = 'integer' if p == 'id' or p.endswith('Id') else 'string'
            lines.append(
                f'        - {{name: {p}, in: path, required: true, '
                f'schema: {{type: {ptype}}}}}'
            )
        if method == 'get' and not params:
            lines.append('        - {$ref: "#/components/parameters/PageQuery"}')
            lines.append('        - {$ref: "#/components/parameters/PerPageQuery"}')
    if method in ('post', 'put', 'patch'):
        lines += [
            '      requestBody:',
            '        content:',
            '          application/json:',
            '            schema: {type: object, additionalProperties: true}',
        ]
    ok = '201' if method == 'post' else '200'
    lines += [
        '      responses:',
        f'        "{ok}": {{description: OK, content: {{application/json: '
        '{schema: {$ref: "#/components/schemas/ApiSuccess"}}}}',
        '        "401": {$ref: "#/components/responses/Unauthorized"}',
        '        "403": {$ref: "#/components/responses/Forbidden"}',
    ]
    if params:
        lines.append('        "404": {$ref: "#/components/responses/NotFound"}')
    if method in ('post', 'put', 'patch'):
        lines.append('        "422": {$ref: "#/components/responses/ValidationError"}')
    return '\n'.join(lines) + '\n'


def main():
    yaml_path = os.path.join(ROOT, 'openapi.yaml')
    text = open(yaml_path).read()
    if not text.endswith('\n'):
        text += '\n'
    documented = documented_ops(text)
    routes = parse_routes()
    missing = [(m, u, h) for (m, u, h) in routes if (u, m) not in documented]
    if not missing:
        print(f'openapi.yaml volledig: {len(routes)} routes gedocumenteerd')
        return 0

    # Groepeer per pad; nieuwe paden achteraan, bestaande paden krijgen de
    # ontbrekende methodes direct onder hun padregel ingevoegd.
    by_path = {}
    for method, url, handler in missing:
        by_path.setdefault(url, []).append((method, handler))

    lines = text.splitlines(keepends=True)
    out = []
    inserted = set()
    for line in lines:
        out.append(line)
        m = re.match(r'^  (/[^:]*):\s*$', line)
        if m and m.group(1) in by_path:
            for method, handler in by_path[m.group(1)]:
                out.append(operation_block(method, m.group(1), handler))
            inserted.add(m.group(1))

    text = ''.join(out)
    for url in sorted(by_path):
        if url in inserted:
            continue
        text += f'\n  {url}:\n'
        for method, handler in by_path[url]:
            text += operation_block(method, url, handler)

    open(yaml_path, 'w').write(text)
    print(f'{len(missing)} operaties toegevoegd; totaal {len(routes)} routes')
    return 0


if __name__ == '__main__':
    sys.exit(main())
