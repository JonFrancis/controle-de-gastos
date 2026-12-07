const allowedAdvisory = 'https://github.com/advisories/GHSA-c6wh-w8c3-cv3g';

let input = '';
for await (const chunk of process.stdin) {
    input += chunk;
}

let report;
try {
    report = JSON.parse(input);
} catch {
    console.error('A auditoria do Electron não retornou JSON válido.');
    process.exit(1);
}

const vulnerabilities = report.vulnerabilities;
const entries = vulnerabilities && typeof vulnerabilities === 'object' ? Object.entries(vulnerabilities) : null;
if (!entries || report.metadata?.vulnerabilities?.total !== entries.length) {
    console.error('A auditoria do Electron retornou um relatório incompleto.');
    process.exit(1);
}

const affectedByAllowedAdvisory = new Set();
let unexpected = false;

for (const [name, vulnerability] of entries) {
    if (!Array.isArray(vulnerability.via) || vulnerability.via.length === 0) {
        unexpected = true;
        console.error(`Origem não identificada: ${name}`);
        continue;
    }

    for (const cause of vulnerability.via) {
        if (typeof cause === 'string') {
            if (!Object.hasOwn(vulnerabilities, cause)) {
                unexpected = true;
                console.error(`Dependência vulnerável desconhecida: ${name} → ${cause}`);
            }
        } else if (cause?.url === allowedAdvisory) {
            affectedByAllowedAdvisory.add(name);
        } else {
            unexpected = true;
            console.error(`Alerta não autorizado: ${name} → ${cause?.url ?? 'sem URL'}`);
        }
    }
}

let previousSize;
do {
    previousSize = affectedByAllowedAdvisory.size;
    for (const [name, vulnerability] of entries) {
        if (vulnerability.via?.some((cause) => typeof cause === 'string' && affectedByAllowedAdvisory.has(cause))) {
            affectedByAllowedAdvisory.add(name);
        }
    }
} while (affectedByAllowedAdvisory.size !== previousSize);

for (const [name] of entries) {
    if (!affectedByAllowedAdvisory.has(name)) {
        unexpected = true;
        console.error(`Alerta sem relação com a exceção: ${name}`);
    }
}

if (unexpected) {
    process.exit(1);
}

console.log(`Auditoria concluída: ${entries.length} pacote(s) afetado(s) somente por ${allowedAdvisory}.`);
