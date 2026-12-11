import { expect } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import { mkdir, readFile, writeFile, rename, rm } from 'node:fs/promises';
import { join } from 'node:path';

export async function control(email, action, event) {
    const directory = 'storage/framework/testing-m04';
    await mkdir(directory, { recursive: true });
    const id = randomUUID();
    const request = join(directory, `${id}.request.json`);
    const result = join(directory, `${id}.result.json`);
    const temporary = `${request}.tmp`;
    await writeFile(temporary, JSON.stringify({ email, action, event }));
    await rename(temporary, request);
    let response;
    await expect.poll(async () => { try { response = JSON.parse(await readFile(result, 'utf8')); return true; } catch { return false; } }, { timeout: 15000, message: 'El controlador CLI aislado debe completar el fixture.' }).toBe(true);
    await rm(result); expect(response.ok).toBe(true); return response.result;
}
